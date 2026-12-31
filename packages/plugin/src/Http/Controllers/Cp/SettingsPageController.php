<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Cp\Data\ActionItem;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Gql;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\File;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Nodes\TemplateContent;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\View\HtmlStack;
use CraftCms\Cms\View\TemplateMode;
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
use Solspace\Freeform\Library\Configuration\TwigAccessUpgrade;
use Solspace\Freeform\Library\Cp\NativeClientScreen;
use Solspace\Freeform\Library\Cp\SettingsPageContext;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\OverviewCardHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Helpers\StringHelper as FreeformStringHelper;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\SettingsLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Notifications\NotificationFilesService;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function CraftCms\Cms\template;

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

    public function index(): CpScreenResponse|RedirectResponse
    {
        $this->requireSettingsAccess();
        if (!$this->settings->isAllowAdminEdit()) {
            return $this->redirectToCp('freeform/settings/statuses');
        }

        $freeform = Freeform::getInstance();
        $title = Freeform::t('Settings');
        $navigation = $this->settings->getSettingsNavigation();
        $cards = $this->settings->getOverviewCards($navigation);
        $overview = OverviewCardHelper::groupByAccess($cards, $freeform->edition());

        $cardGroups = [];
        foreach ($overview['cards'] as $card) {
            $handle = $card['group']['handle'] ?? '';
            $cardGroups[$handle]['title'] = $card['group']['title'] ?? null;
            $cardGroups[$handle]['cards'][] = $card;
        }

        $crumbItems = [];
        foreach ($navigation as $handle => $item) {
            if (!isset($item['heading'])) {
                $crumbItems[] = new ActionItem()
                    ->label(strip_tags($item['title']))
                    ->href(Url::cpUrl('freeform/settings/'.$handle))
                ;
            }
        }

        $content = template('freeform/_components/native-overview-search', $overview + [
            'cardGroups' => $cardGroups,
            'label' => Freeform::t('Search settings'),
            'placeholder' => Freeform::t('Search settings…'),
            'emptyMessage' => Freeform::t('No settings pages match your search.'),
        ], TemplateMode::Cp);

        return new CpScreenResponse()
            ->title($title)
            ->crumbs([
                new ActionItem()->label($freeform->name)->href(Url::cpUrl('freeform')),
                new ActionItem()->label($title)->items($crumbItems),
            ])
            ->ui(
                Ui::make([TemplateContent::make('freeform-settings-overview', $content)->trusted()]),
                props: ['contentMaxWidth' => false],
            )
        ;
    }

    public function defaultView(): RedirectResponse
    {
        return $this->redirectToCp(SettingsPageContext::defaultViewPath($this->settings));
    }

    public function formMonitor(): CpScreenResponse|RedirectResponse|Response
    {
        $this->requireSettingsAccess();

        if ($this->settings->isFormMonitorEnabledAndAuthorized()) {
            return $this->redirectToCp('freeform/integrations/single/FormMonitor');
        }

        if (NativeClientScreen::isEnabled()) {
            $title = Freeform::t('Form Monitor');
            $items = [];
            foreach ($this->settings->getSettingsNavigation() as $handle => $item) {
                if (!isset($item['heading'])) {
                    $items[] = new ActionItem()
                        ->label(strip_tags($item['title']))
                        ->href(Url::cpUrl('freeform/settings/'.$handle))
                        ->selected('form-monitor' === $handle)
                    ;
                }
            }

            $stylesheet = ResourceUrlHelper::publishedUrl('@freeform-resources/css/cp/service-introduction/service-introduction.css');
            if ($stylesheet) {
                app(HtmlStack::class)->cssFile($stylesheet);
            }
            $content = template('freeform/settings/_form-monitor-intro', templateMode: TemplateMode::Cp);

            return new CpScreenResponse()
                ->title($title)
                ->crumbs([
                    new ActionItem()->label(Freeform::getInstance()->name)->href(Url::cpUrl('freeform')),
                    new ActionItem()->label(Freeform::t('Settings'))->href(Url::cpUrl('freeform/settings')),
                    new ActionItem()->label($title)->items($items),
                ])
                ->ui(Ui::make([
                    TemplateContent::make('freeform-form-monitor-intro', $content)->trusted(),
                ]))
            ;
        }

        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, SettingsLegacyAsset::class);

        return $this->renderCpTemplate('freeform/settings/form-monitor', ['readOnly' => false]);
    }

    public function section(string $section): CpScreenResponse|RedirectResponse|Response
    {
        $this->requireSettingsAccess();

        if (!self::isKnownSection($section) || ('submission-replies' === $section && !Freeform::getInstance()->isPro())) {
            throw new NotFoundHttpException('Page does not exist');
        }

        $target = SettingsPageContext::redirectTarget($section);
        if ($target) {
            return $this->redirectToCp($target);
        }

        return $this->page($section);
    }

    public function saveSettings(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $this->requireSettingsAccess();
        $section = $request->route('section');
        if ('submission-replies' === $section && !Freeform::getInstance()->isPro()) {
            throw new NotFoundHttpException('Page does not exist');
        }

        if (!$this->settings->isAllowAdminEdit()) {
            return $this->jsonPayload(['success' => false], 403);
        }

        $post = $this->body($request);
        $postData = $post['settings'] ?? [];
        if (!\is_array($postData)) {
            $postData = [];
        }

        if (!PermissionHelper::isAdmin() && array_intersect(array_keys($postData), [
            'allowFileTemplateEdit',
            'allowedUploadVolumes',
            'classicUploadMaxFiles',
            'classicUploadMaxMiB',
            'fillWithGet',
            'bypassSpamCheckOnLoggedInUsers',
        ])) {
            throw new AccessDeniedHttpException();
        }

        if (\array_key_exists('defaults', $postData)) {
            if (!\is_array($postData['defaults'])) {
                throw new BadRequestHttpException(Freeform::t('Invalid setting value.'));
            }

            $defaults = TwigAccessUpgrade::defaults($postData['defaults']);
            if (\array_key_exists('twigAccess', $defaults)) {
                if (!PermissionHelper::isAdmin()) {
                    throw new AccessDeniedHttpException();
                }

                if (!\in_array($defaults['twigAccess'], TwigAccessUpgrade::MODES, true)) {
                    throw new BadRequestHttpException(Freeform::t('Invalid setting value.'));
                }
            }

            $postData['defaults'] = $defaults;
        }

        $this->validateEditionSettings($postData);
        foreach (['headlessEnabled', 'requireMcpDestructiveConfirmation', 'allowMcpSubmissionValues', 'allowDelegatedAdvancedTwigEditing', 'allowAdvancedSaveRedirectTwig'] as $setting) {
            if (!\array_key_exists($setting, $postData)) {
                continue;
            }

            if (!PermissionHelper::isAdmin()) {
                throw new AccessDeniedHttpException();
            }

            if ('headlessEnabled' === $setting && null !== app(HeadlessAccessService::class)->getConfiguredEnabled()) {
                unset($postData[$setting]);

                continue;
            }

            $postData[$setting] = match ($postData[$setting]) {
                true, 1, '1' => true,
                false, 0, '0', '' => false,
                default => throw new BadRequestHttpException(Freeform::t('Invalid setting value.')),
            };
        }

        if (\array_key_exists('purgableFormIds', $postData) && '*' === $postData['purgableFormIds']) {
            $postData['purgableFormIds'] = null;
        }

        $oldSettings = $this->settingsModel();
        $headlessChanged = isset($postData['headlessEnabled']) && $oldSettings->headlessEnabled !== $postData['headlessEnabled'];
        $oldManagedPingerEnabled = isset($postData['managedPingerEnabled']) ? (bool) $oldSettings->managedPingerEnabled : null;
        $oldIntervalSeconds = isset($postData['queuePingMinIntervalMinutes']) ? (int) $oldSettings->queuePingMinIntervalSeconds : null;
        $returnPath = $section ? 'freeform/settings/'.$section : 'freeform/settings';

        if ($this->settings->saveSettings($postData)) {
            Flash::success(Freeform::t('Freeform settings saved.'));

            if ($headlessChanged) {
                Gql::invalidateCaches();
            }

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

            return $this->redirectAfterSave($post['redirect'] ?? null, $returnPath);
        }

        $errors = Freeform::getInstance()->getSettings()->getErrors();
        Flash::error(implode("\n", FreeformStringHelper::flattenArrayValues($errors)));

        return $this->redirectAfterSave($post['redirect'] ?? null, $returnPath);
    }

    public function addEmailTemplate(Request $request): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);
        if (!$this->settingsModel()->allowFileTemplateEdit) {
            throw new AccessDeniedHttpException(Freeform::t('Creating file based notification templates is prohibited'));
        }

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
                $errors[] = Freeform::t('Template {name} already exists', ['name' => $templateName.$extension]);
            } else {
                try {
                    if ('email' === $kind) {
                        app(NotificationFilesService::class)->create($templateName, $sampleId ?: null);
                    } else {
                        File::writeToFile($templatePath, $settings->getSuccessTemplateContent($sampleId ?: null));
                    }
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

    private function page(?string $section): CpScreenResponse|Response
    {
        $this->requireSettingsAccess();

        return $this->renderCpScreen(
            SettingsPageContext::template($section),
            SettingsPageContext::variables($section),
        );
    }

    private function validateEditionSettings(array $settings): void
    {
        $proOnly = [
            'controlPanelIcon',
            'allowEmailResponses',
            'emailResponseWorkflow',
            'emailResponseSubject',
            'emailResponseGreeting',
            'emailResponseSignature',
            'emailReplyRetentionDays',
            'allowAdvancedSaveRedirectTwig',
        ];

        if (!Freeform::getInstance()->isPro() && array_intersect($proOnly, array_keys($settings))) {
            throw new AccessDeniedHttpException();
        }
    }

    private function settingsModel(): Settings
    {
        return $this->settings->getSettingsModel();
    }
}
