<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\File;
use CraftCms\Cms\Support\Flash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\ManagedPingerDeleteJob;
use Solspace\Freeform\Jobs\ManagedPingerDeregisterJob;
use Solspace\Freeform\Jobs\ManagedPingerRegisterJob;
use Solspace\Freeform\Library\Codepack\MessageTemplateSamples;
use Solspace\Freeform\Library\Cp\SettingsPageContext;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\StringHelper as FreeformStringHelper;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\SettingsLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP: Settings pages + mutations.
 *
 * Port of Yii `SettingsController` pages and mutations:
 *
 *  GET …/settings[/{section}|/form-monitor] — pages
 *  POST …/settings/save-settings — section form saves
 *  POST …/settings/add-email-template | add-success-template — AJAX sample writers
 *  POST …/settings/disable-pinger | delete-pinger — Form Monitor pinger AJAX
 *
 * assets via {@see SettingsPageContext}.
 */
final class SettingsPageController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    private const TEMPLATE_NAME_PATTERN = '/^[a-zA-Z0-9][a-zA-Z0-9 _-]{0,79}$/D';

    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function index(): RedirectResponse|Response
    {
        if ($this->settings->isAllowAdminEdit()) {
            return $this->page(null);
        }

        return $this->redirectToCp('freeform/settings/statuses');
    }

    public function defaultView(): RedirectResponse
    {
        return $this->redirectToCp(SettingsPageContext::defaultViewPath($this->settings));
    }

    public function formMonitor(): RedirectResponse|Response
    {
        $this->requireSettingsAccess();

        if ($this->settings->isFormMonitorEnabledAndAuthorized()) {
            return $this->redirectToCp('freeform/integrations/single/FormMonitor');
        }

        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, SettingsLegacyAsset::class);

        return $this->renderCpTemplate('freeform/settings/form-monitor', ['readOnly' => false]);
    }

    public function section(string $section): RedirectResponse|Response
    {
        $this->requireSettingsAccess();

        if (!self::isKnownSection($section)) {
            throw new NotFoundHttpException('Page does not exist');
        }

        $target = SettingsPageContext::redirectTarget($section);
        if ($target) {
            return $this->redirectToCp($target);
        }

        return $this->page($section);
    }

    public function saveSettings(Request $request): JsonResponse|RedirectResponse|Response
    {
        $this->requireSettingsAccess();

        if (!$this->settings->isAllowAdminEdit()) {
            return $this->jsonPayload(['success' => false], 403);
        }

        $post = $this->body($request);
        $postData = $post['settings'] ?? [];
        if (!\is_array($postData)) {
            $postData = [];
        }

        if (\array_key_exists('purgableFormIds', $postData) && '*' === $postData['purgableFormIds']) {
            $postData['purgableFormIds'] = null;
        }

        $oldSettings = $this->settingsModel();
        $oldManagedPingerEnabled = isset($postData['managedPingerEnabled']) ? (bool) $oldSettings->managedPingerEnabled : null;
        $oldIntervalSeconds = isset($postData['queuePingMinIntervalMinutes']) ? (int) $oldSettings->queuePingMinIntervalSeconds : null;

        if ($this->settings->saveSettings($postData)) {
            Flash::success(Freeform::t('Freeform settings saved.'));

            if (isset($postData['purgableSubmissionAgeInDays']) || isset($postData['purgableSpamAgeInDays'])) {
                Cache::forget(SettingsService::CACHE_KEY_PURGE);
            }

            if (isset($postData['managedPingerEnabled']) || isset($postData['queuePingMinIntervalMinutes'])) {
                $settings = $this->settingsModel();
                $newManagedPingerEnabled = (bool) $settings->managedPingerEnabled;
                $newIntervalSeconds = (int) $settings->queuePingMinIntervalSeconds;

                if (isset($postData['managedPingerEnabled']) && $oldManagedPingerEnabled !== $newManagedPingerEnabled) {
                    app(FreeformQueueHandler::class)->push($newManagedPingerEnabled ? new ManagedPingerRegisterJob() : new ManagedPingerDeregisterJob());
                } elseif (isset($postData['queuePingMinIntervalMinutes']) && $oldIntervalSeconds !== $newIntervalSeconds && $newManagedPingerEnabled) {
                    app(FreeformQueueHandler::class)->push(new ManagedPingerRegisterJob());
                }
            }

            return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/settings');
        }

        $errors = Freeform::getInstance()->getSettings()->getErrors();
        Flash::error(implode("\n", FreeformStringHelper::flattenArrayValues($errors)));

        return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/settings');
    }

    public function addEmailTemplate(Request $request): JsonResponse
    {
        return $this->addMessageTemplate($request, 'email');
    }

    public function addSuccessTemplate(Request $request): JsonResponse
    {
        return $this->addMessageTemplate($request, 'success');
    }

    public function disablePinger(Request $request): JsonResponse
    {
        return $this->togglePinger($request, delete: false);
    }

    public function deletePinger(Request $request): JsonResponse
    {
        return $this->togglePinger($request, delete: true);
    }

    public static function isKnownSection(string $section): bool
    {
        return \in_array($section, SettingsPageContext::SECTIONS, true);
    }

    private function addMessageTemplate(Request $request, string $kind): JsonResponse
    {
        $this->requireSettingsAccess();

        $errors = [];
        $settings = $this->settingsModel();
        $extension = '.twig';
        $post = $this->body($request);

        $templateDirectory = 'email' === $kind
            ? $settings->getAbsoluteEmailTemplateDirectory()
            : $settings->getAbsoluteSuccessTemplateDirectory();
        $sampleId = (string) ($post['sample'] ?? '');
        $sample = $sampleId ? MessageTemplateSamples::get($kind, $sampleId) : null;
        $templateName = $sample['fileName'] ?? ($post['templateName'] ?? null);

        if ($sampleId && !$sample) {
            $errors[] = Freeform::t('Choose a valid sample template');
        } elseif (!$templateDirectory) {
            $errors[] = 'email' === $kind
                ? Freeform::t('No custom template directory specified in settings')
                : Freeform::t('No success template directory specified in settings');
        } elseif ($templateName && preg_match(self::TEMPLATE_NAME_PATTERN, (string) $templateName)) {
            $templateName = FreeformStringHelper::toSnakeCase((string) $templateName);
            $templatePath = $templateDirectory.'/'.$templateName.$extension;
            if (file_exists($templatePath)) {
                $errors[] = Freeform::t("Template '{name}' already exists", ['name' => $templateName.$extension]);
            } else {
                try {
                    $content = 'email' === $kind
                        ? $settings->getEmailTemplateContent($sampleId ?: null)
                        : $settings->getSuccessTemplateContent($sampleId ?: null);
                    File::writeToFile($templatePath, $content);
                } catch (FreeformException $exception) {
                    $errors[] = $exception->getMessage();
                }
            }
        } else {
            $errors[] = Freeform::t('Enter a valid template name');
        }

        return $this->jsonPayload([
            'templateName' => $templateName,
            'errors' => $errors,
        ]);
    }

    private function togglePinger(Request $request, bool $delete): JsonResponse
    {
        $this->requireSettingsAccess();

        try {
            $settings = $this->settingsModel();
            $settings->managedPingerEnabled = false;

            if (!Plugins::savePluginSettings(Freeform::getInstance(), $settings->toArray())) {
                throw new \RuntimeException('Failed to save settings');
            }

            app(FreeformQueueHandler::class)->push($delete ? new ManagedPingerDeleteJob() : new ManagedPingerDeregisterJob());

            return $this->jsonPayload([
                'success' => true,
                'message' => $delete
                    ? Freeform::t('Pinger deleted successfully.')
                    : Freeform::t('Pinger disabled successfully.'),
            ]);
        } catch (\Throwable $exception) {
            return $this->jsonPayload([
                'success' => false,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function page(?string $section): Response
    {
        $this->requireSettingsAccess();

        return $this->renderCpTemplate(
            SettingsPageContext::template($section),
            SettingsPageContext::variables($section),
        );
    }

    private function settingsModel(): Settings
    {
        return $this->settings->getSettingsModel();
    }
}
