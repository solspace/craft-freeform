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

namespace Solspace\Freeform\Services;

use craft\helpers\ProjectConfig as ProjectConfigHelper;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Mcp\SecurityPolicy;
use Solspace\Freeform\Events\Freeform\RegisterSettingsNavigationEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Single\FormMonitor\FormMonitor;
use Solspace\Freeform\Integrations\Single\Honeypot\Honeypot;
use Solspace\Freeform\Library\Configuration\SettingsSearchIndex;
use Solspace\Freeform\Library\DataObjects\Form\Defaults\Defaults;
use Solspace\Freeform\Library\DataObjects\FormTemplate;
use Solspace\Freeform\Library\Helpers\BooleanHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Templates\TemplateLocator;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Notifications\Components\Recipients\Recipient;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Services\Pro\DigestService;
use Symfony\Component\Finder\Finder;

class SettingsService extends BaseService
{
    public const CACHE_KEY_PURGE = 'freeform-purge-cache-key';
    public const CACHE_TTL_SECONDS = 60 * 60; // 1 hour

    public const EVENT_REGISTER_SETTINGS_NAVIGATION = 'registerSettingsNavigation';

    /** @var Settings */
    private static $settingsModel;

    public function getPluginName(): ?string
    {
        return $this->getSettingsModel()->pluginName;
    }

    public function showMcpSettings(): bool
    {
        return \Craft::$app->get('mcp')->getSettings()->enabled;
    }

    public function isFreeformHoneypotEnabled(?Form $form = null): bool
    {
        if ($this->isBypassSpamCheckOnLoggedInUsers() && \Craft::$app->getUser()->id) {
            return false;
        }

        if ($form) {
            $integrationProvider = \Craft::$container->get(FormIntegrationsProvider::class);
            $honeypot = $integrationProvider->getSingleton($form, Honeypot::class);

            return (bool) $honeypot;
        }

        return false;
    }

    public function isSpamBehaviorSimulatesSuccess(): bool
    {
        return Settings::PROTECTION_SIMULATE_SUCCESS === $this->getSettingsModel()->spamProtectionBehavior;
    }

    public function isSpamBehaviorDisplayErrors(): bool
    {
        return Settings::PROTECTION_DISPLAY_ERRORS === $this->getSettingsModel()->spamProtectionBehavior;
    }

    public function isSpamBehaviorReloadForm(): bool
    {
        return Settings::PROTECTION_RELOAD_FORM === $this->getSettingsModel()->spamProtectionBehavior;
    }

    public function getFormTemplateDirectory(): ?string
    {
        return $this->getSettingsModel()->getAbsoluteFormTemplateDirectory();
    }

    public function getSuccessTemplateDirectory(): ?string
    {
        return $this->getSettingsModel()->getAbsoluteSuccessTemplateDirectory();
    }

    public function getSolspaceFormTemplateDirectory(): string
    {
        return __DIR__.'/../templates/_templates/formatting';
    }

    /**
     * @return FormTemplate[]
     *
     * @throws \InvalidArgumentException
     */
    public function getSolspaceFormTemplates(): array
    {
        return $this->getTemplatesIn($this->getSolspaceFormTemplateDirectory());
    }

    /**
     * @return FormTemplate[]
     */
    public function getCustomFormTemplates(): array
    {
        return $this->getTemplatesIn($this->getFormTemplateDirectory());
    }

    /**
     * @return FormTemplate[]
     */
    public function getSuccessTemplates(): array
    {
        $templates = [];
        $templateDirectoryPath = $this->getSuccessTemplateDirectory();

        if (!$templateDirectoryPath) {
            return [];
        }

        if (!is_dir($templateDirectoryPath)) {
            return $templates;
        }

        $rootFiles = (new Finder())
            ->files()
            ->in($templateDirectoryPath)
            ->depth(0)
            ->sortByName()
            ->name('*.twig')
        ;

        foreach ($rootFiles as $file) {
            $templates[] = new FormTemplate($file->getRealPath(), $templateDirectoryPath);
        }

        return $templates;
    }

    public function isFooterScripts(): bool
    {
        return Settings::SCRIPT_INSERT_LOCATION_FOOTER === $this->getSettingsModel()->scriptInsertLocation;
    }

    public function isHeaderScripts(): bool
    {
        return Settings::SCRIPT_INSERT_LOCATION_HEADER === $this->getSettingsModel()->scriptInsertLocation;
    }

    public function isFormScripts(): bool
    {
        return Settings::SCRIPT_INSERT_LOCATION_FORM === $this->getSettingsModel()->scriptInsertLocation;
    }

    public function isManualScripts(): bool
    {
        return Settings::SCRIPT_INSERT_LOCATION_MANUAL === $this->getSettingsModel()->scriptInsertLocation;
    }

    public function scriptInsertType(): string
    {
        return $this->getSettingsModel()->scriptInsertType;
    }

    public function isFormSubmitDisable(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->formSubmitDisable);
    }

    public function isRememberSubmitOrder(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->rememberPageSubmitOrder);
    }

    public function isAutoScrollToErrors(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->autoScrollToErrors);
    }

    public function isAutoScroll(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->autoScroll);
    }

    public function isUseIdempotencyKey(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->useIdempotencyKey);
    }

    public function isRemoveNewlines(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->removeNewlines);
    }

    public function isExportLabels(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->exportLabels);
    }

    public function isExportHandlesAsNames(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->exportHandlesAsNames);
    }

    public function isExportTrackedUrlParameters(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->exportTrackedUrlParameters);
    }

    public function isSitesEnabled(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->sitesEnabled);
    }

    public function isAbTestsEnabled(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->abTests);
    }

    public function isFillWithGet(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->fillWithGet);
    }

    public function isAllowDashesInFieldHandles(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->allowDashesInFieldHandles);
    }

    public function isUpdateSearchIndexes(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->updateSearchIndexes);
    }

    public function getPurgableSubmissionAgeInDays(): ?int
    {
        $age = $this->getSettingsModel()->purgableSubmissionAgeInDays;

        if (null === $age || '' === $age || (int) $age <= 0) {
            return null;
        }

        return $age;
    }

    public function getPurgableSpamAgeInDays(): ?int
    {
        $age = $this->getSettingsModel()->purgableSpamAgeInDays;

        if (null === $age || '' === $age || (int) $age <= 0) {
            return null;
        }

        return $age;
    }

    public function getPurgableUnfinalizedAssetAgeInMinutes(): ?int
    {
        $age = $this->getSettingsModel()->purgableUnfinalizedAssetAgeInMinutes;

        if (null === $age || '' === $age || (int) $age <= 0) {
            return Settings::DEFAULT_UNFINALIZED_ASSET_AGE_MINUTES;
        }

        return $age;
    }

    public function isRenderFormHtmlInCpViews(): bool
    {
        return $this->getSettingsModel()->renderFormHtmlInCpViews;
    }

    public function getQueuePriority(): ?int
    {
        return $this->getSettingsModel()->queuePriority;
    }

    public function getQueuePingToken(): ?string
    {
        return $this->getSettingsModel()->queuePingToken;
    }

    public function isManagedPingerEnabled(): bool
    {
        return (bool) $this->getSettingsModel()->managedPingerEnabled;
    }

    public function disablePinging(): void
    {
        $settings = $this->getSettingsModel();
        $settings->managedPingerEnabled = false;

        \Craft::$app->plugins->savePluginSettings(Freeform::getInstance(), $settings->toArray());
    }

    public function getSettingsModel(): Settings
    {
        if (null === self::$settingsModel) {
            $plugin = Freeform::getInstance();
            self::$settingsModel = $plugin->getSettings();
        }

        return self::$settingsModel;
    }

    public function getSettingsNavigation(): array
    {
        $loggingStyle = $this->getSettingsModel()->getEffectiveLoggingStyle();
        $logs = Freeform::getInstance()->logger->getLogNavigation('classic' === $loggingStyle);
        $solspaceAiNavItem = null;
        if (PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS)) {
            $plugin = Freeform::getInstance();
            $solspaceAiNavItem = ['title' => Freeform::t('SolspaceAI')];
        }

        $nav = [
            'setup' => $this->canUseSetupGuide() ? ['title' => Freeform::t('Setup Guide')] : null,
            'general' => ['title' => Freeform::t('General Settings')],
            'form-behavior' => ['title' => Freeform::t('Form Behavior')],
            'queue-processing' => ['title' => Freeform::t('Queue Processing')],
            'form-builder' => ['title' => Freeform::t('Form Builder')],
            'limited-users' => ['title' => Freeform::t('Limited Users')],
            'spam' => ['title' => Freeform::t('Spam Protection')],
            'template-manager' => ['title' => Freeform::t('Template Manager')],
            'statuses' => ['title' => Freeform::t('Statuses')],
            'submission-replies' => Freeform::getInstance()->isPro() ? ['title' => Freeform::t('Submission Replies')] : null,
            'content-integrations' => ['title' => Freeform::t('Content Integrations')],
            'demo-templates' => ['title' => Freeform::t('Demo Templates')],
            'ai' => $solspaceAiNavItem,
            'hdalerts' => ['heading' => Freeform::t('System Health')],
            'notices-and-alerts' => ['title' => Freeform::t('Notices & Alerts')],
            'security-checkup' => \Craft::$app->getUser()->getIsAdmin() ? ['title' => Freeform::t('Security Checkup')] : null,
            'diagnostics' => ['title' => Freeform::t('Diagnostics')],
            'activity' => ['title' => Freeform::t('Logging')],
        ];

        if ($logs) {
            $nav['hdlogs'] = ['heading' => Freeform::t('Logs')];
            foreach ($logs as $route => $label) {
                $nav[$route] = ['title' => Freeform::t($label)];
            }
        }

        $nav = array_filter($nav);

        $event = new RegisterSettingsNavigationEvent($nav);
        $this->trigger(self::EVENT_REGISTER_SETTINGS_NAVIGATION, $event);

        return $event->getNavigation();
    }

    public function getOverviewCards(array $navigation): array
    {
        $details = [
            'setup' => ['list', 'Walk through initial setup and configure Freeform defaults.'],
            'general' => ['settings', 'Configure the control panel, file uploads, and submission defaults.'],
            'submission-replies' => ['mail', 'Set up email replies, tracking, and message defaults.'],
            'form-behavior' => ['sliders', 'Control how forms submit, display errors, and load scripts and styles.'],
            'queue-processing' => ['clock', 'Choose which tasks run in the background and configure queue pings.'],
            'form-builder' => ['layout', 'Configure the builder’s templates, toolbars, and HTML blocks.'],
            'limited-users' => ['users', 'Define which form builder features limited user groups can access.'],
            'spam' => ['shield', 'Manage spam handling, submission throttling, and automatic cleanup.'],
            'template-manager' => ['profile', 'Manage the templates used for forms, notifications, and success messages.'],
            'statuses' => ['list', 'Create and organize the statuses used for submissions.'],
            'content-integrations' => ['plug', 'Configure supported content integrations and field containers.'],
            'demo-templates' => ['layout', 'Install sample templates for trying Freeform on the front end.'],
            'ai' => ['sparkles', 'Review SolspaceAI usage, credits, and billing.'],
            'surveys' => ['chart', 'Set default chart types and reporting preferences for surveys and polls.'],
            'notices-and-alerts' => ['bell', 'Set up update notices, error alerts, and scheduled digest emails.'],
            'form-monitor' => ['pulse', 'Set up Form Monitor to check that your forms can be submitted.'],
            'security-checkup' => ['shield', 'Review advanced Twig, public HTML embeds, and advanced forwarding destinations.'],
            'diagnostics' => ['pulse', 'Check Freeform’s configuration, database, and system health.'],
            'activity' => ['list', 'Configure which events Freeform records and how long it keeps them.'],
            'error-log' => ['shield', 'Review errors recorded in Freeform’s technical log.'],
            'integrations-log' => ['plug', 'Review events and errors recorded by integrations.'],
            'email-log' => ['mail', 'Review events and errors related to email delivery.'],
        ];

        $canAccessForms = PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_ACCESS);
        $proAccess = [
            'limited-users' => $canAccessForms,
            'submission-replies' => isset($navigation['submission-replies']),
            'ai' => $canAccessForms && isset($navigation['ai']),
            'surveys' => isset($navigation['surveys']),
        ];

        // Keep edition- or permission-restricted features discoverable on the overview.
        $navigation += [
            'submission-replies' => ['title' => Freeform::t('Submission Replies')],
            'ai' => ['title' => Freeform::t('SolspaceAI')],
            'surveys' => ['title' => Freeform::t('Surveys & Polls')],
        ];

        $cards = [];
        $group = null;
        foreach ($navigation as $handle => $item) {
            if (isset($item['heading'])) {
                $group = ['handle' => $handle, 'title' => $item['heading']];

                continue;
            }

            if (!isset($item['title'])) {
                continue;
            }

            [$icon, $description] = $details[$handle] ?? ['settings', null];
            $additionalLabels = [];
            if ('general' === $handle) {
                $additionalLabels[] = 'Enable Headless API';
                if (Freeform::getInstance()->isPro()) {
                    $additionalLabels[] = 'Control Panel Icon';
                }
                if ($this->showMcpSettings()) {
                    $additionalLabels[] = 'Allow destructive MCP actions without confirmation';
                    $additionalLabels[] = 'Allow MCP clients to read submission answers';
                }
            }
            if ('form-behavior' === $handle) {
                $additionalLabels = match ($this->getSettingsModel()->sessionContext) {
                    Settings::CONTEXT_TYPE_SESSION, Settings::CONTEXT_TYPE_DATABASE => ['Freeform Session Context', 'Session Length', 'Amount of active forms per user'],
                    Settings::CONTEXT_TYPE_PAYLOAD => ['Secret key'],
                    default => ['Freeform Session Context'],
                };
                if (Freeform::getInstance()->isPro()) {
                    $additionalLabels[] = SaveRedirectTwig::LABEL;
                }
            }
            if ('queue-processing' === $handle && $this->isFormMonitorEnabledAndAuthorized()) {
                $additionalLabels = ['Use Queue Pinging Service', 'Pinging Interval'];
                if ($this->getSettingsModel()->managedPingerEnabled) {
                    $additionalLabels[] = 'Manage Queue Pinging Service';
                }
            }

            $card = [
                'title' => $item['title'],
                'description' => $description ? Freeform::t($description) : null,
                'url' => 'freeform/settings/'.$handle,
                'icon' => $icon,
                'canAccess' => $proAccess[$handle] ?? true,
                'group' => $group,
                'searchSettings' => SettingsSearchIndex::forPage($handle, $additionalLabels),
            ];

            if (\array_key_exists($handle, $proAccess)) {
                $card['edition'] = Freeform::EDITION_PRO;
            }

            $cards[] = $card;
        }

        return $cards;
    }

    public function isSpamFolderEnabled(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->spamFolderEnabled);
    }

    public function isDisplayFeed(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->displayFeed);
    }

    public function isAjaxEnabledByDefault(): bool
    {
        return $this->getSettingsModel()->defaults->settings->processing->ajax->getValue();
    }

    public function isSectionASetting(string $sectionName): bool
    {
        $nonSettingSections = [
            'limited-users',
            'statuses',
            'pdf-templates',
            'error-log',
            'integrations-log',
            'email-log',
            'diagnostics',
            'integrations/email-marketing',
            'integrations/crm',
            'integrations/payment-gateways',
            'integrations/captchas',
            'integrations/spam-blocking',
            'integrations/elements',
            'integrations/webhooks',
            'integrations/single',
            'integrations/other',
        ];

        return !\in_array($sectionName, $nonSettingSections, true);
    }

    public function isAllowAdminEdit(): bool
    {
        return \Craft::$app->getConfig()->getGeneral()->allowAdminChanges;

        return true;
    }

    public function canUseSetupGuide(): bool
    {
        return PermissionHelper::isAdmin() && $this->isAllowAdminEdit();
    }

    public function getFailedNotificationRecipients(): RecipientCollection
    {
        return $this->getRecipientCollection($this->getSettingsModel()->alertNotificationRecipients ?? '');
    }

    public function isErrorNotificationEnabled(): bool
    {
        return $this->getErrorNotificationRecipients()->count() > 0;
    }

    public function getErrorNotificationRecipients(): RecipientCollection
    {
        return $this->getRecipientCollection($this->getSettingsModel()->errorNotificationRecipients ?? '');
    }

    public function getDigestRecipients(): RecipientCollection
    {
        return $this->getRecipientCollection($this->getSettingsModel()->digestRecipients ?? '');
    }

    public function getDigestFrequency(): int
    {
        return (int) ($this->getSettingsModel()->digestFrequency ?? DigestService::FREQUENCY_WEEKLY_MONDAYS);
    }

    public function getClientDigestRecipients(): RecipientCollection
    {
        return $this->getRecipientCollection($this->getSettingsModel()->clientDigestRecipients ?? '');
    }

    public function getClientDigestFrequency(): int
    {
        return (int) ($this->getSettingsModel()->clientDigestFrequency ?? DigestService::FREQUENCY_WEEKLY_MONDAYS);
    }

    public function isDigestOnlyOnProduction(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->digestOnlyOnProduction);
    }

    public function getBadgeCount(int $integrationNoticeCount = 0): ?int
    {
        $type = $this->getSettingsModel()->badgeType;
        if (!$type) {
            return null;
        }

        if ('integrations' === $type) {
            return $integrationNoticeCount;
        }

        $freeform = Freeform::getInstance();
        if ('submissions' === $type) {
            return $freeform->submissions->getSubmissionCount();
        }

        if ('spam' === $type) {
            return $freeform->spamSubmissions->getSubmissionCount(null, null, true);
        }

        $includeIntegrationNotices = \in_array($type, ['errors-with-integrations', 'notices-with-integrations'], true);
        $total = $includeIntegrationNotices ? $integrationNoticeCount : 0;
        if ('all' === $type || 'notices' === $type) {
            $total += $freeform->feed->getUnreadCount();
        }

        if ('all' === $type || 'errors' === $type || $includeIntegrationNotices) {
            if (PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS) || PermissionHelper::checkPermission(Freeform::PERMISSION_ACTIVITY_ACCESS)) {
                $total += match ($this->getSettingsModel()->getEffectiveLoggingStyle()) {
                    'classic' => PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS) ? $freeform->logger->getErrorLogLineCount() : 0,
                    'activity' => $freeform->get('activity')->getErrorCount(),
                    default => 0,
                };
            }
        }

        return $total;
    }

    public function isHtmlBlockTwigConfigManaged(): bool
    {
        // Craft replaces the entire defaults section when it is supplied by the PHP config file.
        $config = \Craft::$app->getConfig()->getConfigFromFile('freeform');

        return \is_array($config) && \array_key_exists('defaults', $config);
    }

    public function saveSettings(array $data): bool
    {
        // Normalize pinging-related settings before saving
        $data = $this->normalizePingingSettings($data);

        $plugin = Freeform::getInstance();
        $configuredValue = $this->isHtmlBlockTwigConfigManaged() ? $plugin->getSettings()->defaults->allowAdvancedHtmlBlockTwig : null;
        $plugin->setSettings($data);

        $allSettings = $plugin->getSettings()->toArray();
        $mcpOverrides = SecurityPolicy::getConfigOverrides();
        if (null !== $configuredValue || $mcpOverrides) {
            // Saving other settings must not copy file overrides into Project Config.
            $stored = \Craft::$app->getProjectConfig()->get('plugins.freeform.settings') ?? [];
            if (null !== $configuredValue) {
                $storedDefaults = new Defaults(ProjectConfigHelper::unpackAssociativeArray($stored['defaults'] ?? []));
                $allSettings['defaults']['allowAdvancedHtmlBlockTwig'] = $storedDefaults->allowAdvancedHtmlBlockTwig;
            }

            if ($mcpOverrides) {
                $allSettings = array_replace($allSettings, array_intersect_key([
                    SecurityPolicy::ALLOW_WITHOUT_CONFIRMATION => \array_key_exists(SecurityPolicy::ALLOW_WITHOUT_CONFIRMATION, $stored)
                        ? true === $stored[SecurityPolicy::ALLOW_WITHOUT_CONFIRMATION]
                        : false === ($stored['requireMcpDestructiveConfirmation'] ?? null),
                    SecurityPolicy::ALLOW_SUBMISSION_VALUES => true === ($stored[SecurityPolicy::ALLOW_SUBMISSION_VALUES] ?? null),
                ], $mcpOverrides));
            }
        }

        try {
            return \Craft::$app->plugins->savePluginSettings($plugin, $allSettings);
        } finally {
            if (null !== $configuredValue) {
                $plugin->getSettings()->defaults->allowAdvancedHtmlBlockTwig = $configuredValue;
            }
            foreach ($mcpOverrides as $setting => $value) {
                $plugin->getSettings()->{$setting} = $value;
            }
        }
    }

    public function getPluginJsPath(): string
    {
        return 'js/scripts/front-end/plugin/freeform.js';
    }

    public function getPluginCssPath(): string
    {
        return 'css/front-end/plugin/freeform.css';
    }

    public function isFormFieldShowOnlyAllowedForms(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->formFieldShowOnlyAllowedForms);
    }

    public function isNotificationQueueEnabled(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->useQueueForEmailNotifications);
    }

    public function isIntegrationQueueEnabled(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->useQueueForIntegrations);
    }

    public function isAiFieldQueueEnabled(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->useQueueForAiFields);
    }

    public function isBypassSpamCheckOnLoggedInUsers(): bool
    {
        return BooleanHelper::normalize($this->getSettingsModel()->bypassSpamCheckOnLoggedInUsers);
    }

    public function isFormMonitorEnabledAndAuthorized(): bool
    {
        try {
            $record = IntegrationRecord::find()
                ->where(['class' => FormMonitor::class])
                ->one()
            ;

            if (!$record || !$record->enabled) {
                return false;
            }

            $model = Freeform::getInstance()->integrations->getById((int) $record->id);
            if (!$model) {
                return false;
            }

            $integration = $model->getIntegrationObject();
            if (!$integration instanceof FormMonitor) {
                return false;
            }

            return (bool) ($integration->getApiKey() && $integration->getRequestToken());
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function normalizePingingSettings(array $data): array
    {
        // Auto-manage endpoint when managed pinger is toggled
        if (\array_key_exists('managedPingerEnabled', $data)) {
            $managed = (bool) $data['managedPingerEnabled'];
            if ($managed) {
                // Ensure token exists
                $existingToken = $this->getSettingsModel()->queuePingToken;

                if (empty($data['queuePingToken']) && !$existingToken) {
                    $data['queuePingToken'] = \Craft::$app->getSecurity()->generateRandomString(32);
                }
            }
        }

        // Convert UI minutes to seconds if provided
        if (\array_key_exists('queuePingMinIntervalMinutes', $data)) {
            $minutes = (int) $data['queuePingMinIntervalMinutes'];
            if ($minutes > 0) {
                $data['queuePingMinIntervalSeconds'] = max(5, $minutes * 60);
            }
            unset($data['queuePingMinIntervalMinutes']);
        }

        return $data;
    }

    private function getTemplatesIn(?string $path): array
    {
        if (!$path) {
            return [];
        }

        $locator = \Craft::$container->get(TemplateLocator::class);

        return $locator->locate($path);
    }

    private function getRecipientCollection(string $emails): RecipientCollection
    {
        $recipients = array_map(
            static fn (string $email) => new Recipient($email, isTemplate: true),
            StringHelper::extractSeparatedValues($emails)
        );

        return new RecipientCollection($recipients);
    }
}
