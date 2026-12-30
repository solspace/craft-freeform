<?php

namespace Solspace\Freeform\Library\Configuration;

use craft\helpers\UrlHelper;
use craft\models\Site;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\DarkModeTipHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SecurityCheckupTipHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Services\ActivityHealthService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\SettingsService;

class FreeformConfig implements \JsonSerializable
{
    private const EXPRESS_LIMIT_FORMS = 1;
    private const EXPRESS_LIMIT_FIELDS = 20;

    private array $config = [];

    public function __construct(
        SettingsService $settings,
        LimitedUserChecker $limitedUserChecker,
    ) {
        $plugin = Freeform::getInstance();
        $settingsModel = $settings->getSettingsModel();
        $edition = $plugin->edition();
        $advancedSaveRedirectTwigEnabled = $plugin->isPro() && $settingsModel->getAdvancedSaveRedirectTwigEnabled();
        $canOrganizeForms = PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE);
        $headless = \Craft::$container->get(HeadlessAccessService::class);
        $canManageHeadlessAccess = $headless->isEnabled() && PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE_HEADLESS_ACCESS);
        $limitations = $limitedUserChecker->getAll();
        if (!$canOrganizeForms) {
            $limitations['layout.fieldManager'] = false;
        }

        $currentSiteId = SitesHelper::getCurrentCpPageSiteId();
        $sites = \Craft::$app->sites->getEditableSites();
        if (empty($sites)) {
            $sites = [\Craft::$app->sites->getCurrentSite()];
        }

        $editorLanguage = match (strtolower(strtok(\Craft::$app->language, '-_'))) {
            'fr' => 'fr-FR',
            'de' => 'de',
            'it' => 'it',
            'nl' => 'nl',
            default => null,
        };

        $this->config = [
            'templates' => [
                'native' => (bool) $settingsModel->defaults->includeSampleTemplates,
                'canCreate' => $settingsModel->allowBuilderTemplateCreation,
                'toolbar' => $settingsModel->emailNotificationToolbarConfiguration,
                'method' => $settingsModel->emailTemplateMethod,
                'allowFileTemplateEdit' => $settingsModel->allowFileTemplateEdit && AdvancedTwig::canEditSource($settingsModel),
            ],
            'feed' => $settings->isDisplayFeed(),
            'limits' => [
                'forms' => $edition->isAtLeast(Freeform::EDITION_LITE) ? 0 : self::EXPRESS_LIMIT_FORMS,
                'fields' => $edition->isAtLeast(Freeform::EDITION_LITE) ? 0 : self::EXPRESS_LIMIT_FIELDS,
            ],
            'metadata' => [
                'craft' => [
                    'version' => \Craft::$app->version,
                    'locale' => \Craft::$app->locale->id,
                ],
                'freeform' => [
                    'version' => $plugin->getVersion(),
                    'canCreate' => PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_CREATE),
                    'formCreationOptions' => $settingsModel->getEnabledFormCreationOptions(),
                    'defaultAiIntegration' => $settingsModel->defaultAiIntegration,
                    'canOrganizeForms' => $canOrganizeForms,
                    'canDelete' => PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_DELETE),
                    'canChangeAdminSettings' => PermissionHelper::isAdmin(),
                    'canManageHtmlEmbeds' => PermissionHelper::isAdmin(),
                    'canManageLegacyFormTwig' => PermissionHelper::isAdmin(),
                    'advancedTwigEditWarning' => AdvancedTwig::canEditSource($settingsModel) ? null : Freeform::t(AdvancedTwig::EDIT_DENIED),
                    'advancedSaveRedirectTwigEnabled' => $advancedSaveRedirectTwigEnabled,
                    'htmlBlockTwigEnabled' => $settingsModel->defaults->twigInHtml,
                    'advancedHtmlBlockTwigEnabled' => $settingsModel->defaults->allowAdvancedHtmlBlockTwig,
                    'canManageAdvancedUploadLocationTwig' => \Craft::$app->getUser()->getIsAdmin(),
                    'canManageAdvancedSlackTwig' => PermissionHelper::isAdmin(),
                    'canManageHeadlessAccess' => $canManageHeadlessAccess,
                    'configuredHeadlessForms' => (object) ($canManageHeadlessAccess ? $headless->getConfiguredFormAccess() : []),
                    'canUseSetupGuide' => $settings->canUseSetupGuide(),
                    'darkModeTip' => DarkModeTipHelper::getConfig(),
                    'securityCheckupTip' => SecurityCheckupTipHelper::getConfig(),
                    'canViewActivity' => ActivityHealthService::canAccess($settingsModel->getEffectiveLoggingStyle()),
                ],
                'tinymce' => [
                    'stylesPath' => \Craft::$app->assetManager->getPublishedUrl('@freeform/Resources/css/cp/tinymce/style.css', true),
                    ...($editorLanguage ? [
                        'language' => $editorLanguage,
                        'language_url' => \Craft::$app->assetManager->getPublishedUrl('@freeform/Resources/js/external/tinymce-langs/'.$editorLanguage.'.js', true),
                    ] : []),
                ],
            ],
            'editions' => [
                'edition' => $plugin->edition,
                'tiers' => $plugin->edition()->getEditions(),
            ],
            'sites' => [
                'enabled' => SitesHelper::isEnabled(),
                'current' => $currentSiteId,
                'list' => array_map(
                    static fn (Site $site) => [
                        'id' => $site->id,
                        'name' => $site->name,
                        'handle' => $site->handle,
                        'primary' => $site->primary,
                        'embedUrl' => UrlHelper::siteUrl('freeform/embed/__FREEFORM_HANDLE__', siteId: $site->id),
                        'embedScriptUrl' => UrlHelper::siteUrl('freeform/embed.js', siteId: $site->id),
                    ],
                    $sites,
                ),
            ],
            'permissions' => [
                'settings' => PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS),
                'abTests' => $plugin->isPro() && $settings->isAbTestsEnabled() ? $this->getPermission(
                    Freeform::PERMISSION_AB_ACCESS,
                    Freeform::PERMISSION_AB_MANAGE,
                ) : 'none',
                'integrations' => $this->getPermission(
                    Freeform::PERMISSION_INTEGRATIONS_ACCESS,
                    Freeform::PERMISSION_INTEGRATIONS_MANAGE,
                ),
                'notifications' => $this->getPermission(
                    Freeform::PERMISSION_NOTIFICATIONS_ACCESS,
                    Freeform::PERMISSION_NOTIFICATIONS_MANAGE,
                ),
            ],
            'limitations' => [
                'items' => $limitations,
            ],
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->config;
    }

    private function getPermission(string $access, string $manage): string
    {
        if (PermissionHelper::checkPermission($manage)) {
            return 'manage';
        }
        if (PermissionHelper::checkPermission($access)) {
            return 'access';
        }

        return 'none';
    }
}
