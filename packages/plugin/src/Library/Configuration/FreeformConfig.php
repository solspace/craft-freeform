<?php

namespace Solspace\Freeform\Library\Configuration;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Services\ActivityHealthService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\SettingsService;

class FreeformConfig implements \JsonSerializable
{
    /** @deprecated Use {@see NativeApiRoutes::ENV_FLAG} */
    public const ENV_NATIVE_API = NativeApiRoutes::ENV_FLAG;

    /** Where native routes live, relative to the CP trigger. Must match `routes/cp.php`. */
    public const NATIVE_API_PREFIX = 'freeform/api/native/';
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
        $canOrganizeForms = PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE);
        $headless = app(HeadlessAccessService::class);
        $canManageHeadlessAccess = $headless->isEnabled() && PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE_HEADLESS_ACCESS);
        $limitations = $limitedUserChecker->getAll();
        if (!$canOrganizeForms) {
            $limitations['layout.fieldManager'] = false;
        }

        $currentSiteId = SitesHelper::getCurrentCpPageSiteId();
        $sites = Sites::getEditableSites()->all();
        if (empty($sites)) {
            $sites = [Sites::getCurrentSite()];
        }

        $locale = I18N::getLocale()->id;
        $editorLanguage = match (strtolower(strtok($locale, '-_'))) {
            'fr' => 'fr-FR',
            'de' => 'de',
            'it' => 'it',
            'nl' => 'nl',
            default => null,
        };

        $this->config = [
            'api' => self::buildApiConfig(),
            'templates' => [
                'native' => (bool) $settingsModel->defaults->includeSampleTemplates,
                'canCreate' => $settingsModel->allowBuilderTemplateCreation,
                'toolbar' => $settingsModel->emailNotificationToolbarConfiguration,
                'method' => $settingsModel->emailTemplateMethod,
                'allowFileTemplateEdit' => $settingsModel->allowFileTemplateEdit,
            ],
            'limits' => [
                'forms' => $edition->isAtLeast(Freeform::EDITION_LITE) ? 0 : self::EXPRESS_LIMIT_FORMS,
                'fields' => $edition->isAtLeast(Freeform::EDITION_LITE) ? 0 : self::EXPRESS_LIMIT_FIELDS,
            ],
            'metadata' => [
                'craft' => [
                    'is5' => version_compare(Cms::version(), '5.0.0', '>='),
                    'version' => Cms::version(),
                    'locale' => $locale,
                ],
                'freeform' => [
                    'version' => $plugin->getVersion(),
                    'canCreate' => PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_CREATE),
                    'formCreationOptions' => $settingsModel->getEnabledFormCreationOptions(),
                    'defaultAiIntegration' => $settingsModel->defaultAiIntegration,
                    'canOrganizeForms' => $canOrganizeForms,
                    'canDelete' => PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_DELETE),
                    'canManageHtmlEmbeds' => PermissionHelper::isAdmin(),
                    'canManageRedirectTwig' => PermissionHelper::isAdmin(),
                    'canEditAdvancedRedirectTwig' => PermissionHelper::isAdmin() || $settingsModel->allowDelegatedAdvancedTwigEditing,
                    'advancedSaveRedirectTwigEnabled' => $plugin->isPro() && $settingsModel->getAdvancedSaveRedirectTwigEnabled(),
                    'htmlBlockTwigAccess' => $settingsModel->defaults->twigAccess,
                    'canManageHeadlessAccess' => $canManageHeadlessAccess,
                    'configuredHeadlessForms' => (object) ($canManageHeadlessAccess ? $headless->getConfiguredFormAccess() : []),
                    'canUseSetupGuide' => $settings->canUseSetupGuide(),
                    'canViewActivity' => ActivityHealthService::canAccess(),
                ],
                'tinymce' => [
                    'stylesPath' => ResourceUrlHelper::publishedUrl('@freeform/Resources/css/cp/tinymce/style.css', true),
                    ...($editorLanguage ? [
                        'language' => $editorLanguage,
                        'language_url' => ResourceUrlHelper::publishedUrl('@freeform/Resources/js/external/tinymce-langs/'.$editorLanguage.'.js', true),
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
                        'embedUrl' => Url::siteUrl('freeform/embed/__FREEFORM_HANDLE__', siteId: $site->id),
                        'embedScriptUrl' => Url::siteUrl('freeform/embed.js', siteId: $site->id),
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

    public static function isNativeApiEnabled(): bool
    {
        return NativeApiRoutes::isEnabled();
    }

    /**
     * Turns router entries into `{methods, pattern}` matchers (pattern relative to `freeform/api/native/`,
     * anchored, PCRE/JS-compatible), skipping everything that is not a native Freeform API route.
     *
     * @param array<array{uri: string, methods: string[], wheres?: array<string, string>}> $routes
     *
     * @return array<array{methods: string[], pattern: string}>
     */
    public static function collectNativeRoutes(array $routes): array
    {
        $collected = [];
        foreach ($routes as $route) {
            $position = strpos($route['uri'], self::NATIVE_API_PREFIX);
            if (false === $position) {
                continue;
            }

            $relative = substr($route['uri'], $position + \strlen(self::NATIVE_API_PREFIX));
            $wheres = $route['wheres'] ?? [];

            $pattern = preg_replace_callback(
                '/\{(\w+)(\?)?\}/',
                static function (array $match) use ($wheres): string {
                    $regex = $wheres[$match[1]] ?? '[^/]+';

                    return '(?:'.$regex.')';
                },
                self::quoteLiteralParts($relative),
            );

            $methods = array_values(array_diff($route['methods'], ['HEAD', 'OPTIONS']));
            if (!$methods || '' === $relative) {
                continue;
            }

            $collected[] = ['methods' => $methods, 'pattern' => '^'.$pattern.'$'];
        }

        return $collected;
    }

    /**
     * Builder API switch. With native API on (default; `FREEFORM_NATIVE_API=0` to roll back) the client
     * (`@ff-client/utils/native-api`) rewrites `freeform/api/<path>` to `freeform/api/native/<path>` for every
     * route listed in `nativeRoutes`. The list comes from the Laravel router, so it cannot drift from
     * `routes/cp.php` / `routes/web.php`.
     */
    private static function buildApiConfig(): array
    {
        if (!self::isNativeApiEnabled()) {
            return ['native' => false, 'nativeRoutes' => []];
        }

        $routes = [];
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $routes[] = ['uri' => $route->uri(), 'methods' => $route->methods(), 'wheres' => $route->wheres];
        }

        return ['native' => true, 'nativeRoutes' => self::collectNativeRoutes($routes)];
    }

    /** Escapes regex metacharacters outside of `{param}` placeholders. */
    private static function quoteLiteralParts(string $uri): string
    {
        $parts = preg_split('/(\{\w+\??\})/', $uri, -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY);

        return implode('', array_map(
            static fn (string $part): string => preg_match('/^\{\w+\??\}$/', $part) ? $part : preg_quote($part, '/'),
            $parts,
        ));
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
