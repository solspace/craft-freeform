<?php

namespace Solspace\Freeform\Bundles\Navigation;

use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\View\Events\PageTemplateRendering;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Solspace\Freeform\Events\Freeform\RegisterCpSubnavItemsEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Resources\ActivityBadgeLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\FormMergeService;
use Solspace\Freeform\Services\Integrations\IntegrationStatusService;

class NavigationBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        Event::listen(PageTemplateRendering::class, [$this, 'attachActivityBadgeScript']);
        Event::listen(RouteMatched::class, [$this, 'constrainQueueIndicator']);

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterCpSubnavItemsEvent::class, [$this, 'registerNavigationItems'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterCpSubnavItemsEvent::class, [$this, 'attachBadgeCount'])
        ;
    }

    public function constrainQueueIndicator(RouteMatched $event): void
    {
        if (!$event->request->isCpRequest() || $event->request->inertia() || $event->request->wantsJson()) {
            return;
        }

        HtmlStack::css(
            'cp-queue-indicator[visible]{display:block;contain:inline-size;min-inline-size:0;overflow:hidden}',
            key: 'freeform-queue-indicator-width',
        );
    }

    public function attachActivityBadgeScript(PageTemplateRendering $event): void
    {
        if (app()->runningInConsole() || !request()->isCpRequest()
            || request()->routeIs('freeform.api.native.forms.widgets.body')
            || !$this->plugin()->settings->getSettingsModel()->isActivityLoggingEnabled()
            || !(PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS)
                || PermissionHelper::checkPermission(Freeform::PERMISSION_ACTIVITY_ACCESS))) {
            return;
        }

        SoftAssetRegistrar::register(ActivityBadgeLegacyAsset::class);
    }

    public function registerNavigationItems(RegisterCpSubnavItemsEvent $event): void
    {
        $freeform = $this->plugin();

        $canAccessForms = PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_ACCESS);
        $canAccessSubmissions = PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS);
        $canAccessAb = PermissionHelper::checkPermission(Freeform::PERMISSION_AB_ACCESS);
        $canAccessNotifications = PermissionHelper::checkPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);
        $canAccessPdfTemplates = $freeform->isPro() && PermissionHelper::checkPermission(Freeform::PERMISSION_PDF_TEMPLATES_ACCESS);
        $canAccessIntegrations = PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $canAccessExportProfiles = PermissionHelper::checkPermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS);
        $canAccessExportNotifications = PermissionHelper::checkPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_ACCESS);
        $canAccessDataExport = $canAccessForms && PermissionHelper::checkPermission(Freeform::PERMISSION_DATA_EXPORT);
        $canAccessDataImport = $canAccessForms && PermissionHelper::checkPermission(Freeform::PERMISSION_DATA_IMPORT);
        $canMergeForms = FormMergeService::canAccess();

        $canAccessSettings = PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        if ($canAccessForms) {
            $event->addSubnavItem('forms', Freeform::t('Forms'), 'freeform/forms');
        }

        if ($canAccessSubmissions) {
            $event->addSubnavItem('submissions', Freeform::t('Submissions'), 'freeform/submissions');
        }

        $isSpamFolderEnabled = $freeform->settings->isSpamFolderEnabled();
        if ($canAccessSubmissions && $isSpamFolderEnabled) {
            $spamCount = $freeform->spamSubmissions->getSubmissionCount(null, null, true) ?: null;
            $event->addSubnavItem(
                'spam',
                Freeform::t('Spam'),
                'freeform/spam',
                extraOptions: ['badgeCount' => $spamCount],
            );
        }

        if ($canAccessAb && $freeform->isPro() && $freeform->settings->isAbTestsEnabled()) {
            $event->addSubnavItem('ab-tests', Freeform::t('A/B Tests'), 'freeform/ab-tests');
        }

        if ($canAccessNotifications || $canAccessPdfTemplates) {
            $settings = $freeform->settings->getSettingsModel();
            $path = (string) request()->path();
            $subnav = [];
            if ($canAccessNotifications) {
                if (Settings::EMAIL_TEMPLATE_METHOD_FORM !== $settings->emailTemplateMethod) {
                    if (\in_array($settings->emailTemplateStorageType, [Settings::EMAIL_TEMPLATE_STORAGE_TYPE_BOTH, Settings::EMAIL_TEMPLATE_STORAGE_TYPE_FILES], true)) {
                        $subnav['files'] = ['label' => Freeform::t('Files'), 'url' => 'freeform/notifications/files'];
                    }
                    if (\in_array($settings->emailTemplateStorageType, [Settings::EMAIL_TEMPLATE_STORAGE_TYPE_BOTH, Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE], true)) {
                        $subnav['database'] = ['label' => Freeform::t('Database'), 'url' => 'freeform/notifications/database'];
                    }
                }
                $subnav['wrappers'] = ['label' => Freeform::t('Wrappers'), 'url' => 'freeform/notifications/wrappers'];
            }
            if ($canAccessPdfTemplates) {
                $subnav['pdf-templates'] = ['label' => Freeform::t('PDFs'), 'url' => 'freeform/notifications/pdf-templates'];
            }
            foreach ($subnav as $id => &$item) {
                $item['id'] = $id;
                $item['sel'] = str_starts_with($path, $item['url']);
            }
            unset($item);
            $event->addSubnavItem('notifications', Freeform::t('Notifications'), reset($subnav)['url'], extraOptions: [
                'subnav' => $subnav,
                'sel' => str_starts_with($path, 'freeform/notifications'),
            ]);
        }

        if ($canAccessIntegrations) {
            $badgeCount = null;

            try {
                $canManageIntegrations = PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);
                $badgeCount = (new IntegrationStatusService())->getBadgeCount($canManageIntegrations) ?: null;
            } catch (\Throwable) {
                // Integration status may be unavailable while Craft is upgrading.
            }

            $event->addSubnavItem(
                'integrations',
                Freeform::t('Integrations'),
                'freeform/integrations',
                extraOptions: ['badgeCount' => $badgeCount],
            );
        }

        if ($freeform->settings->getSettingsModel()->isActivityLoggingEnabled()
            && ($canAccessSettings || PermissionHelper::checkPermission(Freeform::PERMISSION_ACTIVITY_ACCESS))) {
            $activity = $freeform->activity;
            $badgeCount = $activity->getErrorCount() + $activity->getOperationalWarningCount();
            $event->addSubnavItem(
                'activity',
                Freeform::t('Activity Log'),
                'freeform/activity',
                extraOptions: ['badgeCount' => $badgeCount ?: null],
            );
        }

        $showImportExport = (
            $canAccessExportProfiles
            || $canAccessExportNotifications
            || $canAccessDataExport
            || $canAccessDataImport
            || $canMergeForms
        );

        if ($showImportExport) {
            $path = (string) request()->path();

            $subnav = [];

            if ($canAccessExportProfiles) {
                $subnav['profiles'] = [
                    'id' => 'profiles',
                    'label' => Freeform::t('Profiles'),
                    'url' => 'freeform/export/profiles',
                    'sel' => str_starts_with($path, 'freeform/export/profiles'),
                ];
            }

            if ($canAccessExportNotifications) {
                $subnav['notifications'] = [
                    'id' => 'notifications',
                    'label' => Freeform::t('Notifications'),
                    'url' => 'freeform/export/notifications',
                    'sel' => str_starts_with($path, 'freeform/export/notifications'),
                ];
            }

            if ($canAccessDataExport) {
                $subnav['forms-export'] = [
                    'id' => 'forms-export',
                    'label' => Freeform::t('Export Forms'),
                    'url' => 'freeform/export/forms',
                    'sel' => str_starts_with($path, 'freeform/export/forms'),
                ];
            }

            if ($canAccessDataImport) {
                $subnav['forms-import'] = [
                    'id' => 'forms-import',
                    'label' => Freeform::t('Import Forms'),
                    'url' => 'freeform/import/forms',
                    'sel' => str_starts_with($path, 'freeform/import/forms'),
                ];

                foreach ([
                    'express-forms' => ['Express Forms', 'freeform/import/express-forms'],
                    'formie' => ['Formie (v3)', 'freeform/import/formie/v3'],
                ] as $handle => [$label, $url]) {
                    if (Plugins::isPluginInstalled($handle) && Plugins::isPluginEnabled($handle)) {
                        $subnav['import-'.$handle] = [
                            'id' => 'import-'.$handle,
                            'label' => Freeform::t($label),
                            'url' => $url,
                            'sel' => str_starts_with($path, $url),
                        ];
                    }
                }
            }

            if ($canMergeForms) {
                $subnav['merge'] = [
                    'id' => 'merge',
                    'label' => Freeform::t('Merge Forms'),
                    'url' => 'freeform/export/merge',
                    'sel' => str_starts_with($path, 'freeform/export/merge'),
                ];
            }

            $event->addSubnavItem(
                'export',
                Freeform::t('Import / Export'),
                'freeform/export',
                extraOptions: [
                    'subnav' => $subnav,
                    'sel' => 'freeform/export' === $path
                        || str_starts_with($path, 'freeform/export/')
                        || str_starts_with($path, 'freeform/import/'),
                ],
            );
        }

        if ($canAccessSettings) {
            $path = (string) request()->path();
            $subnav = [];
            $group = null;
            foreach ($freeform->settings->getSettingsNavigation() as $id => $item) {
                if (isset($item['heading'])) {
                    $group = $id;
                    $subnav[$id] = ['id' => $id, 'label' => $item['heading'], 'group' => true, 'subnav' => []];

                    continue;
                }
                $url = 'freeform/settings/'.$id;
                $entry = ['id' => $id, 'label' => strip_tags($item['title']), 'url' => $url, 'sel' => $path === $url || str_starts_with($path, $url.'/')];
                if ($group === null) {
                    $subnav[$id] = $entry;
                } else {
                    $subnav[$group]['subnav'][$id] = $entry;
                }
            }
            $event->addSubnavItem('settings', Freeform::t('Settings'), 'freeform/settings', extraOptions: [
                'subnav' => $subnav,
                'sel' => str_starts_with($path, 'freeform/settings'),
            ]);
        }
    }

    public function attachBadgeCount(RegisterCpSubnavItemsEvent $event): void
    {
        $integrationNoticeCount = $event->getSubnavItems()['integrations']['badgeCount'] ?? 0;
        $badgeCount = $this->plugin()->settings->getBadgeCount($integrationNoticeCount);
        if (!$badgeCount) {
            return;
        }

        $event->addToNav('badgeCount', $badgeCount);
    }
}
