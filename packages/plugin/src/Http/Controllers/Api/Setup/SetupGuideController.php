<?php

namespace Solspace\Freeform\Http\Controllers\Api\Setup;

use CraftCms\Cms\ProjectConfig\ProjectConfigHelper;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\ProjectConfig as ProjectConfigFacade;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Configuration\SetupResources;
use Solspace\Freeform\Library\Configuration\SetupSettings;
use Solspace\Freeform\Library\FileUploads\UploadVolumePolicy;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function CraftCms\Cms\craftAuth;

/**
 * Native Craft 6 CP endpoints — the Setup Guide.
 *
 *  `GET freeform/api/native/setup/options` → {@see self::options()}
 *  `POST freeform/api/native/setup/save` → {@see self::save()}
 *
 * Port of Yii `controllers/SetupController` (legacy `freeform/api/setup/{options,save}`): `SETTINGS_ACCESS`, an
 * administrator in an environment that allows admin changes ({@see SettingsService::canUseSetupGuide()}), the same
 * {@see SetupSettings} / {@see SetupResources} validation, the same `freeform-setup-resources` mutex, DB
 * transaction + idempotency receipt (`freeform-setup`, user, requestId → request fingerprint, 24 h) and the
 * `{redirect}` / 422 `{message, errors}` bodies. Domain exceptions map to the same statuses
 * ({@see self::mapException()}: `InvalidArgument` → 400, `Domain` → 403, `Runtime` → 409).
 *
 * *Diff:* the body is read raw (no Laravel trimming), so `changes` / `original` / `resources` reach the
 * validators exactly as sent.
 *
 * ** / unverified:** settings persistence still goes through `Plugins::savePluginSettings()`
 * + project config; confirm the "Freeform defaults saved." flash appears when smoke-testing.
 */
final class SetupGuideController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public const MUTEX_KEY = 'freeform-setup-resources';

    public const DYNAMIC_CHOICES = ['defaultFormattingTemplate', 'defaultUploadSource', 'defaultAiIntegration'];
    public const ALERT_SETTINGS = ['errorNotificationRecipients', 'clientDigestRecipients', 'clientDigestFrequency'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly IntegrationsService $integrations,
        private readonly UploadVolumePolicy $uploadVolumes,
    ) {}

    public function options(): JsonResponse
    {
        $this->authorizeGuide();

        $settings = $this->settings->getSettingsModel();
        $overrides = $this->overrides();

        $notifications = $settings->defaults->notifications;

        return $this->jsonPayload([
            'values' => SetupSettings::values($settings),
            'locked' => SetupSettings::locked($settings, $overrides),
            'canSave' => $this->settings->isAllowAdminEdit(),
            'catalog' => $this->catalog(),
            'notificationDefaults' => [
                'admin' => (string) $notifications->admin->template->getValue(),
                'emailField' => (string) $notifications->emailField->template->getValue(),
            ],
            'canCreateTemplates' => PermissionHelper::checkPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE)
                && !$notifications->admin->template->isLocked()
                && !$notifications->emailField->template->isLocked()
                && !isset($overrides['defaults']['notifications']),
            'canUseAlerts' => Freeform::getInstance()->edition()->isAtLeast('lite'),
            'canUseAi' => Freeform::getInstance()->isPro(),
            'canUseAb' => Freeform::getInstance()->isPro(),
            'assetSettingsUrl' => Url::cpUrl('settings/assets'),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $this->authorizeGuide();

        $body = $this->body($request);
        $settings = $this->settings->getSettingsModel();
        $overrides = $this->overrides();

        try {
            $changes = SetupSettings::changes(
                $body['changes'] ?? null,
                $body['original'] ?? null,
                SetupSettings::values($settings),
                SetupSettings::locked($settings, $overrides),
            );
            self::validateChoices(
                $changes,
                Freeform::getInstance()->isPro(),
                Freeform::getInstance()->edition()->isAtLeast('lite'),
                $this->catalog(),
            );

            $resourceInput = $body['resources'] ?? null;
            $resources = $resourceInput ? SetupResources::validate($resourceInput) : [];
        } catch (\Throwable $exception) {
            throw self::mapException($exception);
        }

        $hasResources = isset($resources['profile']) || isset($resources['templates']);
        if ($hasResources && isset($resources['templates'])) {
            $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);
        }

        $lock = $hasResources ? Cache::lock(self::MUTEX_KEY, 5) : null;
        if ($lock && !$lock->get()) {
            throw new ConflictHttpException(Freeform::t('Another setup is being saved. Try again.'));
        }

        $before = $settings->toArray();

        try {
            $receiptKey = $hasResources ? 'freeform-setup:'.craftAuth()->id().':'.$resources['requestId'] : null;
            $fingerprint = self::fingerprint($body['changes'] ?? null, $body['original'] ?? null, $resources);

            if ($receiptKey && ($receipt = Cache::get($receiptKey))) {
                if ($receipt !== $fingerprint) {
                    throw new \RuntimeException('This setup was already applied. Reload the guide before making more changes.');
                }

                return $this->jsonPayload(['redirect' => Url::cpUrl('freeform/welcome')]);
            }

            if ($changes || $hasResources) {
                // Patch stored values, never copy PHP overrides or unrelated model defaults.
                $stored = ProjectConfigHelper::unpackAssociativeArrays(ProjectConfigFacade::get('plugins.freeform.settings') ?? []);
                $stored = SetupSettings::merge($stored, $changes);
                if ($hasResources) {
                    $stored = DB::transaction(static function () use ($resources, $settings, $stored, $overrides) {
                        return (new SetupResources())->create($resources, $settings, $stored, $overrides);
                    });
                }

                if (!Plugins::savePluginSettings(Freeform::getInstance(), $stored)) {
                    $errors = $settings->getErrors();
                    $settings->setAttributes($before, false);

                    return $this->jsonPayload([
                        'message' => Freeform::t('Settings could not be saved. Review the settings and try again.'),
                        'errors' => $errors,
                    ], 422);
                }

                if ($receiptKey) {
                    Cache::put($receiptKey, $fingerprint, 86400);
                }
            }
        } catch (\Throwable $exception) {
            $settings->setAttributes($before, false);

            throw self::mapException($exception);
        } finally {
            $lock?->release();
        }

        Flash::notice(Freeform::t('Freeform defaults saved.'));

        return $this->jsonPayload(['redirect' => Url::cpUrl('freeform/welcome')]);
    }

    /**
     * Setup-guide domain exceptions → HTTP exceptions (messages are translated like Yii's `Freeform::t($message)`).
     * Anything else is returned unchanged so it surfaces as a 500.
     */
    public static function mapException(\Throwable $exception, ?callable $translate = null): \Throwable
    {
        $translate ??= static fn (string $message): string => Freeform::t($message);

        return match (true) {
            $exception instanceof HttpException => $exception,
            $exception instanceof \DomainException => new AccessDeniedHttpException($translate($exception->getMessage()), $exception),
            $exception instanceof \InvalidArgumentException => new BadRequestHttpException($translate($exception->getMessage()), $exception),
            $exception instanceof \RuntimeException => new ConflictHttpException($translate($exception->getMessage()), $exception),
            default => $exception,
        };
    }

    /**
     * Rejects choices the guide could not have offered. `$catalog` is the `catalog` options payload
     * (`key => list<{value, label}>`).
     *
     * @param array<string, mixed>                                     $changes
     * @param array<string, list<array{value: string, label: string}>> $catalog
     *
     * @throws \InvalidArgumentException
     */
    public static function validateChoices(array $changes, bool $isPro, bool $isLiteOrAbove, array $catalog): void
    {
        if (isset($changes['abTests']) && !$isPro) {
            throw new \InvalidArgumentException('A/B Testing requires Freeform Pro.');
        }

        foreach (array_intersect_key($changes, array_flip(self::DYNAMIC_CHOICES)) as $key => $value) {
            if ('' !== $value && !\in_array($value, array_column($catalog[$key] ?? [], 'value'), true)) {
                throw new \InvalidArgumentException('This setup option is no longer available. Reload the guide.');
            }
        }

        if (array_intersect_key($changes, array_flip(self::ALERT_SETTINGS)) && !$isLiteOrAbove) {
            throw new \InvalidArgumentException('Email alerts and digests require Freeform Lite or Pro.');
        }
    }

    /**
     * Idempotency fingerprint of a setup request (same inputs as the Yii controller).
     */
    public static function fingerprint(mixed $changes, mixed $original, mixed $resources): string
    {
        return hash('sha256', json_encode([$changes, $original, $resources]));
    }

    /**
     * @param iterable<object{getFileName(): string, getName(): string}> $templates
     * @param iterable<object{id: mixed, name: string}>                  $volumes
     * @param iterable<array{uid: string, name: string}>                 $aiIntegrations
     *
     * @return array{defaultFormattingTemplate: list<array{value: string, label: string}>, defaultUploadSource: list<array{value: string, label: string}>, defaultAiIntegration: list<array{value: string, label: string}>}
     */
    public static function catalogPayload(iterable $templates, iterable $volumes, iterable $aiIntegrations): array
    {
        $options = static fn (iterable $items, callable $map): array => array_values(array_map($map, [...$items]));

        return [
            'defaultFormattingTemplate' => $options($templates, static fn ($template): array => ['value' => $template->getFileName(), 'label' => $template->getName()]),
            'defaultUploadSource' => $options($volumes, static fn ($volume): array => ['value' => (string) $volume->id, 'label' => $volume->name]),
            'defaultAiIntegration' => $options($aiIntegrations, static fn (array $integration): array => ['value' => $integration['uid'], 'label' => $integration['name']]),
        ];
    }

    private function authorizeGuide(): void
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        if (!$this->settings->canUseSetupGuide()) {
            // Yii's `beforeAction` runs this for every action, so `save`'s own "cannot be changed" message was unreachable.
            throw new AccessDeniedHttpException(Freeform::t('The Setup Guide requires an administrator and an environment that allows admin changes.'));
        }
    }

    private function catalog(): array
    {
        $templates = array_merge(
            $this->settings->getSettingsModel()->defaults->includeSampleTemplates ? $this->settings->getSolspaceFormTemplates() : [],
            $this->settings->getCustomFormTemplates(),
        );

        $ai = Freeform::getInstance()->isPro() && PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS)
            ? $this->integrations->getEnabledAiIntegrationOptions()
            : [];

        return self::catalogPayload($templates, $this->uploadVolumes->getViewableVolumes(), $ai);
    }

    /**
     * @return array<string, mixed>
     */
    private function overrides(): array
    {
        $file = config('craft.freeform', []);
        $plugins = app(\CraftCms\Cms\Plugin\Plugins::class)->pluginConfigs ?? [];

        return array_replace($file, $plugins['freeform']['settings'] ?? []);
    }
}
