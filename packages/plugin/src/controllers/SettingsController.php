<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\controllers;

use craft\helpers\FileHelper;
use craft\helpers\StringHelper as CraftStringHelper;
use craft\helpers\UrlHelper;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Bundles\Mcp\SecurityPolicy;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\ManagedPingerDeleteJob;
use Solspace\Freeform\Jobs\ManagedPingerDeregisterJob;
use Solspace\Freeform\Jobs\ManagedPingerRegisterJob;
use Solspace\Freeform\Library\Codepack\MessageTemplateSamples;
use Solspace\Freeform\Library\Configuration\SecurityCheckup;
use Solspace\Freeform\Library\Configuration\TwigUsageScan;
use Solspace\Freeform\Library\Configuration\VersionCompatibility;
use Solspace\Freeform\Library\Configuration\VersionStatus;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\ColorHelper;
use Solspace\Freeform\Library\Helpers\DarkModeTipHelper;
use Solspace\Freeform\Library\Helpers\DefaultViewHelper;
use Solspace\Freeform\Library\Helpers\OverviewCardHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SecurityCheckupTipHelper;
use Solspace\Freeform\Library\Helpers\StringHelper as FreeformStringHelper;
use Solspace\Freeform\Library\Integrations\ExternalIntegrations;
use Solspace\Freeform\Library\Integrations\IntegrationIconsAsset;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Resources\Bundles\CodepackBundle;
use Solspace\Freeform\Resources\Bundles\SettingsBundle;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\SettingsService;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

class SettingsController extends BaseController
{
    private const SECURITY_SCAN_SESSION_KEY = 'freeform.securityCheckup.twigScan';

    public function init(): void
    {
        if (!\Craft::$app->request->getIsConsoleRequest()) {
            $this->requireLogin();
        }

        parent::init();
    }

    public function actionIndex(): Response
    {
        $this->requireCpRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        $settings = $this->getSettingsService();
        $navigation = $settings->getSettingsNavigation();
        $cards = $settings->getOverviewCards($navigation);
        $overview = OverviewCardHelper::groupByAccess($cards, Freeform::getInstance()->edition());

        $cardGroups = [];
        foreach ($overview['cards'] as $card) {
            $handle = $card['group']['handle'] ?? '';
            $cardGroups[$handle]['title'] = $card['group']['title'] ?? null;
            $cardGroups[$handle]['cards'][] = $card;
        }

        return $this->renderTemplate('freeform/settings/overview', $overview + [
            'navItems' => $navigation,
            'cardGroups' => $cardGroups,
        ]);
    }

    public function actionFormMonitor(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        if ($this->getSettingsService()->isFormMonitorEnabledAndAuthorized()) {
            return $this->redirect(UrlHelper::cpUrl('freeform/integrations/single/FormMonitor'));
        }

        $this->view->registerAssetBundle(SettingsBundle::class);

        return $this->renderTemplate('freeform/settings/form-monitor', [
            'readOnly' => false,
        ]);
    }

    public function actionSecurityCheckup(): Response
    {
        $this->requireCpRequest();
        $this->requireAdmin(false);

        $scan = \Craft::$app->getSession()->get(self::SECURITY_SCAN_SESSION_KEY);
        if (!\is_array($scan)
            || ($scan['owner'] ?? null) !== \Craft::$app->getUser()->getId()
            || ($scan['origin'] ?? null) !== $this->request->getHostInfo()
        ) {
            \Craft::$app->getSession()->remove(self::SECURITY_SCAN_SESSION_KEY);
            $scan = null;
        }

        return $this->renderSecurityCheckup($scan);
    }

    public function actionSecurityCheckupVersions(): Response
    {
        $this->requirePostRequest();
        $this->requireCpRequest();
        $this->requireAdmin(false);
        $this->requireAcceptsJson();

        $this->response->getHeaders()->set('Cache-Control', 'private, no-store');
        // Release the session before waiting on remote services so other control panel requests can proceed.
        \Craft::$app->getSession()->close();
        $versions = VersionStatus::getGroup($this->request->getBodyParam('group'))
            ?? throw new BadRequestHttpException('Unknown security checkup version group.');
        if (isset($versions['craft']) || isset($versions['php'])) {
            $installed = VersionCompatibility::getInstalledChecks();
            foreach ($versions as $key => $item) {
                $versions[$key] = $item + $installed[$key];
            }
        }

        return $this->asJson([
            'html' => $this->view->renderTemplate('freeform/settings/_security-checkup-version-cards', [
                'versions' => $versions,
                'canViewUpdates' => VersionStatus::canViewUpdates(),
            ]),
        ]);
    }

    public function actionScanSecurityTwig(): Response
    {
        $this->requirePostRequest();
        $this->requireCpRequest();
        $this->requireAdmin(false);

        $this->response->getHeaders()->set('Cache-Control', 'private, no-store');
        $scanner = new TwigUsageScan($this->getFormsService(), $this->getSettingsModel());
        $scan = $scanner->run() + [
            'scannedAt' => time(),
            'owner' => \Craft::$app->getUser()->getId(),
            'origin' => $this->request->getHostInfo(),
        ];
        \Craft::$app->getSession()->set(self::SECURITY_SCAN_SESSION_KEY, $scan);

        $filters = array_intersect_key($this->request->getQueryParams(), array_flip(['site', 'status', 'category', 'q', 'expand']));
        $filters = array_filter($filters, '\is_string');
        $scanUrl = UrlHelper::cpUrl('freeform/settings/security-checkup', ['tab' => 'twig-scan'] + $filters);
        if ($this->request->getAcceptsJson()) {
            return $this->asJson(['html' => $this->view->renderTemplate('freeform/settings/_security-twig-scan', [
                'scanUrl' => $scanUrl,
                'twigScan' => $scan,
                'categories' => SecurityCheckup::CATEGORIES,
                'fileTemplateEditorPaths' => $this->getFileTemplateEditorPaths(),
            ])]);
        }

        return $this->redirect($scanUrl, 303);
    }

    public function actionDefaultView(): Response
    {
        $plugin = Freeform::getInstance();
        $canAccessSubmissions = PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS);
        $defaultView = DefaultViewHelper::resolve($this->getSettingsModel()->defaultView, [
            Freeform::VIEW_FORMS => PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_ACCESS),
            Freeform::VIEW_SUBMISSIONS => $canAccessSubmissions,
            Freeform::VIEW_NOTIFICATIONS => PermissionHelper::checkPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS),
            Freeform::VIEW_SETTINGS => PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS),
            Freeform::VIEW_EXPORT_PROFILES => $plugin->isPro() && PermissionHelper::checkPermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS),
            'spam' => $canAccessSubmissions && $plugin->settings->isSpamFolderEnabled(),
            'ab-tests' => $plugin->isPro() && $plugin->settings->isAbTestsEnabled() && PermissionHelper::checkPermission(Freeform::PERMISSION_AB_ACCESS),
        ]);

        return $this->redirect(UrlHelper::cpUrl("freeform/{$defaultView}"));
    }

    public function actionDismissDarkModeTip(): Response
    {
        $this->requirePostRequest();
        $this->requireAdmin(false);

        \Craft::$app->getUsers()->saveUserPreferences(
            \Craft::$app->getUser()->getIdentity(),
            [DarkModeTipHelper::DISMISSED_PREFERENCE => true]
        );

        return $this->asJson(['success' => true]);
    }

    public function actionDismissSecurityCheckupTip(): Response
    {
        $this->requirePostRequest();
        $this->requireCpRequest();
        $this->requireAdmin(false);

        \Craft::$app->getUsers()->saveUserPreferences(
            \Craft::$app->getUser()->getIdentity(),
            [SecurityCheckupTipHelper::DISMISSED_PREFERENCE => true]
        );

        return $this->asJson(['success' => true]);
    }

    public function actionAddEmailTemplate(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        $this->requirePostRequest();

        $errors = [];
        $settings = $this->getSettingsModel();
        $extension = '.twig';

        $templateDirectory = $settings->getAbsoluteEmailTemplateDirectory();
        $sampleId = (string) \Craft::$app->request->post('sample', '');
        $sample = $sampleId ? MessageTemplateSamples::get('email', $sampleId) : null;
        $templateName = $sample['fileName'] ?? \Craft::$app->request->post('templateName');

        if ($sampleId && !$sample) {
            $errors[] = Freeform::t('Choose a valid sample template');
        } elseif (!$templateDirectory) {
            $errors[] = Freeform::t('No custom template directory specified in settings');
        } else {
            if ($templateName && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9 _-]{0,79}$/D', (string) $templateName)) {
                $templateName = CraftStringHelper::toSnakeCase($templateName);

                $templatePath = $templateDirectory.'/'.$templateName.$extension;
                if (file_exists($templatePath)) {
                    $errors[] = Freeform::t("Template '{name}' already exists", ['name' => $templateName.$extension]);
                } else {
                    try {
                        FileHelper::writeToFile($templatePath, $settings->getEmailTemplateContent($sampleId ?: null));
                    } catch (FreeformException $exception) {
                        $errors[] = $exception->getMessage();
                    }
                }
            } else {
                $errors[] = Freeform::t('Enter a valid template name');
            }
        }

        return $this->asJson([
            'templateName' => $templateName,
            'errors' => $errors,
        ]);
    }

    public function actionAddSuccessTemplate(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        $this->requirePostRequest();

        $errors = [];
        $settings = $this->getSettingsModel();
        $extension = '.twig';

        $templateDirectory = $settings->getAbsoluteSuccessTemplateDirectory();
        $sampleId = (string) \Craft::$app->request->post('sample', '');
        $sample = $sampleId ? MessageTemplateSamples::get('success', $sampleId) : null;
        $templateName = $sample['fileName'] ?? \Craft::$app->request->post('templateName');

        if ($sampleId && !$sample) {
            $errors[] = Freeform::t('Choose a valid sample template');
        } elseif (!$templateDirectory) {
            $errors[] = Freeform::t('No success template directory specified in settings');
        } else {
            if ($templateName && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9 _-]{0,79}$/D', (string) $templateName)) {
                $templateName = CraftStringHelper::toSnakeCase($templateName);

                $templatePath = $templateDirectory.'/'.$templateName.$extension;
                if (file_exists($templatePath)) {
                    $errors[] = Freeform::t("Template '{name}' already exists", ['name' => $templateName.$extension]);
                } else {
                    try {
                        FileHelper::writeToFile($templatePath, $settings->getSuccessTemplateContent($sampleId ?: null));
                    } catch (FreeformException $exception) {
                        $errors[] = $exception->getMessage();
                    }
                }
            } else {
                $errors[] = Freeform::t('Enter a valid template name');
            }
        }

        return $this->asJson(
            [
                'templateName' => $templateName,
                'errors' => $errors,
            ]
        );
    }

    public function actionSaveSettings()
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        $this->requirePostRequest();

        $settingsService = $this->getSettingsService();
        $readOnly = !$settingsService->isAllowAdminEdit();
        if ($readOnly) {
            return;
        }

        $postData = \Craft::$app->request->post('settings', []);
        if (!\is_array($postData)) {
            throw new BadRequestHttpException();
        }

        if (\array_key_exists('defaults', $postData)) {
            if (!\is_array($postData['defaults'])) {
                throw new BadRequestHttpException();
            }

            $defaults = &$postData['defaults'];
            unset($defaults['twigIsolation']);
            if (\array_key_exists('twigInHtml', $defaults) || \array_key_exists('allowAdvancedHtmlBlockTwig', $defaults)) {
                $this->requireCpRequest();
                $this->requireAdmin();
            }
            foreach (['twigInHtml', 'allowAdvancedHtmlBlockTwig'] as $setting) {
                if (!\array_key_exists($setting, $defaults)) {
                    $defaults[$setting] = $settingsService->getSettingsModel()->defaults->{$setting};

                    continue;
                }

                $defaults[$setting] = match ($defaults[$setting]) {
                    true, 1, '1' => true,
                    false, 0, '0', '' => false,
                    default => throw new BadRequestHttpException(),
                };
            }
            unset($defaults);
        }

        if (array_intersect(array_keys($postData), [
            'allowFileTemplateEdit',
            'allowedUploadVolumes',
            'classicUploadMaxFiles',
            'classicUploadMaxMiB',
        ])) {
            $this->requireCpRequest();
            $this->requireAdmin();
        }

        foreach ([SaveRedirectTwig::SETTING, AdvancedTwig::DELEGATED_EDITING] as $setting) {
            if (!\array_key_exists($setting, $postData)) {
                continue;
            }
            $this->requireCpRequest();
            $this->requireAdmin();
            $postData[$setting] = match ($postData[$setting]) {
                true, 1, '1' => true,
                false, 0, '0', '' => false,
                default => throw new BadRequestHttpException(Freeform::t('Choose whether to allow advanced Twig.')),
            };
        }

        if (array_intersect(array_keys($postData), [
            'controlPanelIcon',
            'allowEmailResponses',
            'emailResponseWorkflow',
            'emailResponseSubject',
            'emailResponseGreeting',
            'emailResponseSignature',
            'emailReplyRetentionDays',
        ]) && !Freeform::getInstance()->isPro()) {
            throw new ForbiddenHttpException();
        }

        foreach ([SecurityPolicy::ALLOW_WITHOUT_CONFIRMATION, SecurityPolicy::ALLOW_SUBMISSION_VALUES, 'requireMcpDestructiveConfirmation'] as $setting) {
            if (!\array_key_exists($setting, $postData)) {
                continue;
            }

            $this->requireCpRequest();
            $this->requireAdmin();
            $postData[$setting] = match ($postData[$setting]) {
                true, 1, '1' => true,
                false, 0, '0', '' => false,
                default => throw new BadRequestHttpException(Freeform::t('Invalid MCP security setting.')),
            };
        }

        if (\array_key_exists('headlessEnabled', $postData)) {
            $this->requireCpRequest();
            $this->requireAdmin();

            if (null !== \Craft::$container->get(HeadlessAccessService::class)->getConfiguredEnabled()) {
                unset($postData['headlessEnabled']);
            } else {
                $postData['headlessEnabled'] = match ($postData['headlessEnabled']) {
                    true, 1, '1' => true,
                    false, 0, '0', '' => false,
                    default => throw new BadRequestHttpException(Freeform::t('Invalid headless API setting.')),
                };
            }
        }

        if (\array_key_exists('purgableFormIds', $postData)) {
            $purgableFormIds = $postData['purgableFormIds'];
            if ('*' === $purgableFormIds) {
                $postData['purgableFormIds'] = null;
            }
        }

        $oldSettings = $settingsService->getSettingsModel();
        $headlessChanged = isset($postData['headlessEnabled']) && $oldSettings->headlessEnabled !== $postData['headlessEnabled'];
        $oldManagedPingerEnabled = isset($postData['managedPingerEnabled']) ? (bool) $oldSettings->managedPingerEnabled : null;
        $oldIntervalSeconds = isset($postData['queuePingMinIntervalMinutes']) ? (int) $oldSettings->queuePingMinIntervalSeconds : null;

        if ($settingsService->saveSettings($postData)) {
            \Craft::$app->session->setSuccess(Freeform::t('Freeform settings saved.'));

            if ($headlessChanged) {
                \Craft::$app->getGql()->invalidateCaches();
            }

            if (isset($postData['purgableSubmissionAgeInDays']) || isset($postData['purgableSpamAgeInDays'])) {
                \Craft::$app->cache->delete(SettingsService::CACHE_KEY_PURGE);
            }

            if (isset($postData['managedPingerEnabled']) || isset($postData['queuePingMinIntervalMinutes'])) {
                $settings = $this->getSettingsModel();
                $newManagedPingerEnabled = (bool) $settings->managedPingerEnabled;
                $newIntervalSeconds = (int) $settings->queuePingMinIntervalSeconds;

                if (isset($postData['managedPingerEnabled']) && $oldManagedPingerEnabled !== $newManagedPingerEnabled) {
                    \Craft::$app->queue->push($newManagedPingerEnabled ? new ManagedPingerRegisterJob() : new ManagedPingerDeregisterJob());
                } elseif (isset($postData['queuePingMinIntervalMinutes']) && $oldIntervalSeconds !== $newIntervalSeconds && $newManagedPingerEnabled) {
                    \Craft::$app->queue->push(new ManagedPingerRegisterJob());
                }
            }

            return $this->redirectToPostedUrl();
        }

        $plugin = Freeform::getInstance();
        $errors = $plugin->getSettings()->getErrors();
        \Craft::$app->session->setError(
            implode("\n", FreeformStringHelper::flattenArrayValues($errors))
        );
    }

    public function actionDisablePinger(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);
        $this->requirePostRequest();

        try {
            $settings = Freeform::getInstance()->settings->getSettingsModel();

            // Disable the managed pinger in Freeform settings
            $settings->managedPingerEnabled = false;

            // Save the settings
            if (!\Craft::$app->plugins->savePluginSettings(Freeform::getInstance(), $settings->toArray())) {
                throw new \Exception('Failed to save settings');
            }

            // Queue the deregister job to notify Form Monitor (soft delete)
            \Craft::$app->queue->push(new ManagedPingerDeregisterJob());

            return $this->asJson([
                'success' => true,
                'message' => Freeform::t('Pinger disabled successfully.'),
            ]);
        } catch (\Throwable $e) {
            return $this->asJson([
                'success' => false,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function actionDeletePinger(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);
        $this->requirePostRequest();

        try {
            $settings = Freeform::getInstance()->settings->getSettingsModel();

            // Disable the managed pinger in Freeform settings
            $settings->managedPingerEnabled = false;

            // Save the settings
            if (!\Craft::$app->plugins->savePluginSettings(Freeform::getInstance(), $settings->toArray())) {
                throw new \Exception('Failed to save settings');
            }

            // Queue the delete job to permanently remove from Form Monitor
            \Craft::$app->queue->push(new ManagedPingerDeleteJob());

            return $this->asJson([
                'success' => true,
                'message' => Freeform::t('Pinger deleted successfully.'),
            ]);
        } catch (\Throwable $e) {
            return $this->asJson([
                'success' => false,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function actionProvideSetting(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        $section = \Craft::$app->request->getSegment(3);
        if ('submission-replies' === $section && !Freeform::getInstance()->isPro()) {
            throw new ForbiddenHttpException();
        }

        if ('external-integrations' === $section) {
            return $this->redirect(UrlHelper::cpUrl('freeform/settings/content-integrations'));
        }

        $formattingTemplateList = [];
        if ($this->getSettingsService()->getSettingsModel()->defaults->includeSampleTemplates) {
            $formattingTemplateList[] = ['optgroup' => Freeform::t('Freeform Templates')];
            foreach ($this->getSettingsService()->getSolspaceFormTemplates() as $formTemplate) {
                $formattingTemplateList[] = [
                    'label' => ucwords($formTemplate->getName()),
                    'value' => $formTemplate->getFileName(),
                ];
            }
        }

        $formattingTemplateList[] = ['optgroup' => Freeform::t('Custom Templates')];
        foreach ($this->getSettingsService()->getCustomFormTemplates() as $formTemplate) {
            $formattingTemplateList[] = [
                'label' => ucwords($formTemplate->getName()),
                'value' => $formTemplate->getFileName(),
            ];
        }

        $settingsService = $this->getSettingsService();
        $readOnly = !$settingsService->isAllowAdminEdit() && $settingsService->isSectionASetting($section);
        $settings = $this->getSettingsModel();
        $headlessConfigOverride = null;
        $warnOnHeadlessEnable = false;
        if ('general' === $section) {
            $headless = \Craft::$container->get(HeadlessAccessService::class);
            $headlessConfigOverride = $headless->getConfiguredEnabled();
            if (PermissionHelper::isAdmin() && !$readOnly && null === $headlessConfigOverride && !$settings->headlessEnabled) {
                $warnOnHeadlessEnable = $headless->hasFormsWithPublicAccess($this->getFormsService()->getAllForms());
            }
        }

        $mcpPolicy = 'general' === $section && $settingsService->showMcpSettings() ? [
            SecurityPolicy::ALLOW_WITHOUT_CONFIRMATION => !SecurityPolicy::requiresDestructiveConfirmation(),
            SecurityPolicy::ALLOW_SUBMISSION_VALUES => SecurityPolicy::allowsSubmissionValues(),
        ] : [];

        $this->view->registerAssetBundle(CodepackBundle::class);
        $this->view->registerAssetBundle(SettingsBundle::class);
        if ('form-builder' === $section) {
            $this->view->registerTranslations('freeform', [
                'Preset colors',
                'Choose color',
                'Color value',
                'Custom color',
                'Done',
                'Use Left/Right for saturation and Up/Down for brightness.',
                'Saturation and brightness',
                'Saturation',
                'Brightness',
                'Hue',
                'Transparent',
                ...array_column(ColorHelper::getPalette(), 'label'),
            ]);
        }

        $integrationIcons = 'content-integrations' === $section
            ? $this->view->registerAssetBundle(IntegrationIconsAsset::class)
            : null;
        $integrationIconUrls = [];
        if ($integrationIcons) {
            foreach (array_keys(ExternalIntegrations::DEFINITIONS + ExternalIntegrations::FIELD_CONTAINERS) as $id) {
                $integrationIconUrls[$id] = $this->view->getAssetManager()->getAssetUrl($integrationIcons, 'plugins/'.$id.'.svg', true);
            }
        }

        return $this->renderTemplate(
            'freeform/settings/'.($section ? '_'.(string) $section : ''),
            [
                'forms' => $this->getFormsService()->getAllFormNames(),
                'settings' => $settings,
                'solspaceTemplates' => $this->getSettingsService()->getSolspaceFormTemplates(),
                'formattingTemplateList' => $formattingTemplateList,
                'successTemplateSamples' => MessageTemplateSamples::options('success'),
                'emailTemplateSamples' => MessageTemplateSamples::options('email'),
                'aiIntegrations' => 'general' === $section && Freeform::getInstance()->isPro() ? $this->getIntegrationsService()->getEnabledAiIntegrationOptions() : [],
                'headlessConfigOverride' => $headlessConfigOverride,
                'mcpPolicy' => $mcpPolicy,
                'mcpConfigOverrides' => $mcpPolicy ? SecurityPolicy::getConfigOverrides() : [],
                'htmlBlockTwigConfigManaged' => 'form-builder' === $section && $settingsService->isHtmlBlockTwigConfigManaged(),
                'warnOnHeadlessEnable' => $warnOnHeadlessEnable,
                'readOnly' => $readOnly,
                'darkModeTip' => 'general' === $section ? DarkModeTipHelper::getConfig() : null,
                'externalIntegrations' => 'content-integrations' === $section ? (new ExternalIntegrations())->getCatalog() : [],
                'contentFieldContainers' => 'content-integrations' === $section ? (new ExternalIntegrations())->getFieldContainers() : [],
                'contentFieldContainerGuideUrl' => 'https://github.com/solspace/craft-freeform/blob/v5/packages/plugin/src/Library/Integrations/README.md#matrix-neo-and-content-block-fields',
                'externalIntegrationIconUrls' => $integrationIconUrls,
                'defaultFreeformIconSvg' => ('content-integrations' === $section || ('general' === $section && Freeform::getInstance()->isPro()))
                    ? (new ExternalIntegrations())->getDefaultIconSvg()
                    : '',
            ]
        );
    }

    private function renderSecurityCheckup(?array $twigScan = null): Response
    {
        $this->response->getHeaders()->set('Cache-Control', 'private, no-store');
        $tab = 'twig-scan' === $this->request->getQueryParam('tab') ? 'twig-scan' : 'overview';
        $status = $this->request->getQueryParam('status');
        if (!\in_array($status, ['all', 'enabled', 'disabled'], true)) {
            $status = 'all';
        }
        $category = $this->request->getQueryParam('category');
        if (!\is_string($category) || !isset(SecurityCheckup::CATEGORIES[$category])) {
            $category = '';
        }
        $search = $this->request->getQueryParam('q');
        $search = \is_string($search) ? mb_substr(trim($search), 0, 120) : '';
        $checkup = 'overview' === $tab ? new SecurityCheckup($this->getFormsService()) : null;
        $expandGroup = '' !== $category && '1' === $this->request->getQueryParam('expand');
        $scope = $this->request->getQueryParam('groupScope');
        $partialGroup = $checkup && $this->request->getAcceptsJson() && '' !== $category && \in_array($scope, ['global', 'items'], true);
        $report = $checkup?->getReport($status, $category, $search, $expandGroup || $partialGroup);
        if ($partialGroup) {
            $setting = SecurityCheckup::CATEGORIES[$category];

            return $this->asJson(['html' => $this->view->renderTemplate('freeform/settings/_security-checkup-rows', [
                'setting' => $setting,
                'status' => $status,
                'rows' => $report['sections'][$scope][$setting]['rows'] ?? [],
            ])]);
        }
        $this->view->registerCssFile(\Craft::$app->assetManager->getPublishedUrl('@freeform/Resources/css/shared/status.css', true));

        $path = 'freeform/settings/security-checkup';
        $site = $this->request->getQueryParam('site');
        $siteParams = \is_string($site) && '' !== $site ? ['site' => $site] : [];
        $criteria = ('' !== $category ? ['category' => $category] : []) + ('' !== $search ? ['q' => $search] : []);
        $currentFilters = $siteParams + ['status' => $status] + $criteria + ($expandGroup ? ['expand' => '1'] : []);
        $viewData = [
            'checkupTab' => $tab,
            'path' => $path,
            'siteParams' => $siteParams,
            'criteria' => $criteria,
            'currentFilters' => $currentFilters,
            'expandGroup' => $expandGroup,
            'tabFilters' => $currentFilters,
            'scanUrl' => UrlHelper::cpUrl($path, $currentFilters + ['tab' => 'twig-scan']),
            'status' => $status,
            'categories' => SecurityCheckup::CATEGORIES,
            'category' => $category,
            'search' => $search,
            'report' => $report,
            'twigScan' => $twigScan,
            'fileTemplateEditorPaths' => 'twig-scan' === $tab && $twigScan ? $this->getFileTemplateEditorPaths() : [],
            'readOnly' => false,
        ];
        if ($checkup && $this->request->getAcceptsJson()) {
            return $this->asJson(['html' => $this->view->renderTemplate('freeform/settings/_security-checkup-results', $viewData)]);
        }

        return $this->renderTemplate('freeform/settings/_security-checkup', $viewData + [
            'installedVersions' => $checkup ? VersionCompatibility::getInstalledChecks() : [],
        ]);
    }

    private function getFileTemplateEditorPaths(): array
    {
        $settings = $this->getSettingsModel();
        if (!$settings->allowFileTemplateEdit || !AdvancedTwig::canEditSource()) {
            return [];
        }

        $paths = [];
        foreach ($settings->listTemplatesInEmailTemplateDirectory() as $name) {
            $paths[] = 'freeform/notifications/files/'.rawurlencode($name);
        }

        return $paths;
    }

    private function getSettingsModel(): Settings
    {
        $settingsService = Freeform::getInstance()->settings;

        return $settingsService->getSettingsModel();
    }
}
