<?php

namespace Solspace\Freeform\Bundles\Navigation;

use craft\web\View;
use Solspace\Freeform\Events\Freeform\RegisterCpSubnavItemsEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Resources\Bundles\ActivityBadgeBundle;
use Solspace\Freeform\Services\FormMergeService;
use Solspace\Freeform\Services\Integrations\IntegrationStatusService;
use yii\base\Event;

class NavigationBundle extends FeatureBundle
{
    public function __construct()
    {
        Event::on(View::class, View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE, [$this, 'attachActivityBadgeScript']);

        Event::on(
            Freeform::class,
            Freeform::EVENT_REGISTER_SUBNAV_ITEMS,
            [$this, 'registerNavigationItems']
        );

        Event::on(
            Freeform::class,
            Freeform::EVENT_REGISTER_SUBNAV_ITEMS,
            [$this, 'attachBadgeCount']
        );
    }

    public function attachActivityBadgeScript(): void
    {
        $request = \Craft::$app->getRequest();
        if ($request->getIsConsoleRequest() || !$request->getIsCpRequest()
            || !$this->plugin()->settings->getSettingsModel()->isActivityLoggingEnabled()
            || !(PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS)
                || PermissionHelper::checkPermission(Freeform::PERMISSION_ACTIVITY_ACCESS))) {
            return;
        }

        \Craft::$app->getView()->registerAssetBundle(ActivityBadgeBundle::class);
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
            $event->addSubnavItem('notifications', Freeform::t('Notifications'), $canAccessNotifications ? 'freeform/notifications' : 'freeform/notifications/pdf-templates');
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
            $activity = $freeform->get('activity');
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
            $request = \Craft::$app->getRequest();
            $path = $request->getPathInfo();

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
            $event->addSubnavItem('settings', Freeform::t('Settings'), 'freeform/settings');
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
