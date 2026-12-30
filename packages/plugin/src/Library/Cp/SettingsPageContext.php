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

namespace Solspace\Freeform\Library\Cp;

use Solspace\Freeform\Bundles\Migrations\Notifications\NotificationsMigrator;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Codepack\MessageTemplateSamples;
use Solspace\Freeform\Library\Helpers\DefaultViewHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Integrations\ExternalIntegrations;
use Solspace\Freeform\Library\Resources\CodepackLegacyAsset;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\SettingsCardsLegacyAsset;
use Solspace\Freeform\Library\Resources\SettingsLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Notifications\NotificationDatabaseService;
use Solspace\Freeform\Services\SettingsService;

/**
 * Template context for the Settings CP pages. Extracted from the Yii
 * `SettingsController` so the Yii actions and the native `Http\Controllers\Cp\SettingsPageController` share ONE
 * implementation.
 */
final class SettingsPageContext
{
    /**
     * The `freeform/settings/{section}` pages that render `freeform/settings/_{section}` via
     * `provide-setting` (the empty section is the settings index).
     */
    public const SECTIONS = [
        'general',
        'form-behavior',
        'form-builder',
        'external-integrations',
        'content-integrations',
        'notices-and-alerts',
        'template-manager',
        'spam',
        'queue-processing',
        'submission-replies',
    ];

    /** `external-integrations` was merged into `content-integrations`. */
    public static function redirectTarget(?string $section): ?string
    {
        return 'external-integrations' === $section ? 'freeform/settings/content-integrations' : null;
    }

    /**
     * The CP URL path the `freeform/settings` default-view action sends the user to.
     */
    public static function defaultViewPath(SettingsService $settings): string
    {
        $plugin = Freeform::getInstance();
        $canAccessSubmissions = PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS);
        $defaultView = DefaultViewHelper::resolve($settings->getSettingsModel()->defaultView, [
            Freeform::VIEW_FORMS => PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_ACCESS),
            Freeform::VIEW_SUBMISSIONS => $canAccessSubmissions,
            Freeform::VIEW_NOTIFICATIONS => PermissionHelper::checkPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS),
            Freeform::VIEW_SETTINGS => PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS),
            Freeform::VIEW_EXPORT_PROFILES => $plugin->isPro() && PermissionHelper::checkPermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS),
            'spam' => $canAccessSubmissions && $plugin->settings->isSpamFolderEnabled(),
            'ab-tests' => $plugin->isPro() && $plugin->settings->isAbTestsEnabled() && PermissionHelper::checkPermission(Freeform::PERMISSION_AB_ACCESS),
        ]);

        return "freeform/{$defaultView}";
    }

    /**
     * Template name for a settings section (`freeform/settings/` for the index).
     */
    public static function template(?string $section): string
    {
        return 'freeform/settings/'.($section ? '_'.$section : '');
    }

    /**
     * Registers settings LegacyAssets and returns the variables for {@see self::template()}.
     *
     * @param null|object $view Unused (kept for call-site compatibility); assets use {@see SoftAssetRegistrar}
     *
     * @return array<string, mixed>
     */
    public static function variables(?string $section, ?object $view = null): array
    {
        $freeform = Freeform::getInstance();
        $settingsService = $freeform->settings;

        $formattingTemplateList = [];
        if ($settingsService->getSettingsModel()->defaults->includeSampleTemplates) {
            $formattingTemplateList[] = ['optgroup' => Freeform::t('Freeform Templates')];
            foreach ($settingsService->getSolspaceFormTemplates() as $formTemplate) {
                $formattingTemplateList[] = [
                    'label' => ucwords($formTemplate->getName()),
                    'value' => $formTemplate->getFileName(),
                ];
            }
        }

        $formattingTemplateList[] = ['optgroup' => Freeform::t('Custom Templates')];
        foreach ($settingsService->getCustomFormTemplates() as $formTemplate) {
            $formattingTemplateList[] = [
                'label' => ucwords($formTemplate->getName()),
                'value' => $formTemplate->getFileName(),
            ];
        }

        $readOnly = !$settingsService->isAllowAdminEdit() && $settingsService->isSectionASetting($section);

        $isContentIntegrations = 'content-integrations' === $section;

        SoftAssetRegistrar::register(
            Craft6CpLegacyAsset::class,
            CodepackLegacyAsset::class,
            SettingsLegacyAsset::class,
            SettingsCardsLegacyAsset::class,
        );

        $integrationIconUrls = $isContentIntegrations ? self::softIntegrationIconUrls() : [];
        $formattingTemplateIcons = [];
        $builderOptionIcons = [];
        if ('form-builder' === $section) {
            $builderOptionIcons = json_decode(
                file_get_contents(__DIR__.'/../Helpers/builder-option-icons.json'),
                true,
                flags: \JSON_THROW_ON_ERROR,
            );
            $sharedIcons = json_decode(
                file_get_contents(__DIR__.'/../../templates/_components/icon-paths.json'),
                true,
                flags: \JSON_THROW_ON_ERROR,
            );
            $builderOptionIcons += [
                'reload' => [['d' => $sharedIcons['refresh'], 'transform' => 'translate(24 0) scale(-1 1)']],
                'redirect-return-url' => [['d' => $sharedIcons['arrowRight']]],
                'redirect-entry' => [['d' => $sharedIcons['fileLines']]],
                'limit_once_per_email' => [['d' => $sharedIcons['envelope']]],
                'time' => [['d' => $sharedIcons['clock']]],
            ];
            foreach (['freeform', 'bootstrap', 'tailwind', 'daisyui'] as $family) {
                $formattingTemplateIcons[$family] = ResourceUrlHelper::publishedUrl(
                    "@freeform/codepack/assets/images/formatting-templates/{$family}.svg"
                );
            }
        }

        $headlessConfigOverride = null;
        $warnOnHeadlessEnable = false;
        if ('general' === $section && PermissionHelper::isAdmin()) {
            $headless = app(HeadlessAccessService::class);
            $headlessConfigOverride = $headless->getConfiguredEnabled();
            if (!$readOnly && null === $headlessConfigOverride && !$headless->isEnabled()) {
                $warnOnHeadlessEnable = $headless->hasFormsWithPublicAccess($freeform->forms->getAllForms());
            }
        }

        return [
            'headlessConfigOverride' => $headlessConfigOverride,
            'warnOnHeadlessEnable' => $warnOnHeadlessEnable,
            'controlPanelIconSets' => ControlPanelIconSet::PICKER_SETS,
            'defaultFreeformIconSvg' => 'general' === $section && $freeform->isPro() ? ControlPanelIconSet::logoSvg() : '',
            'forms' => $freeform->forms->getAllFormNames(),
            'settings' => $settingsService->getSettingsModel(),
            'solspaceTemplates' => $settingsService->getSolspaceFormTemplates(),
            'formattingTemplateList' => $formattingTemplateList,
            'formattingTemplateIcons' => $formattingTemplateIcons,
            'builderOptionIcons' => $builderOptionIcons,
            'successTemplateSamples' => MessageTemplateSamples::options('success'),
            'emailTemplateSamples' => MessageTemplateSamples::options('email'),
            'databaseEmailTemplates' => 'template-manager' === $section && !$readOnly && PermissionHelper::isAdmin()
                ? array_filter(app(NotificationDatabaseService::class)->getAll(false), NotificationsMigrator::canConvert(...)) : [],
            'aiIntegrations' => 'form-builder' === $section && $freeform->isPro() ? $freeform->integrations->getEnabledAiIntegrationOptions() : [],
            'readOnly' => $readOnly,
            'externalIntegrations' => $isContentIntegrations ? (new ExternalIntegrations())->getCatalog() : [],
            'contentFieldContainers' => $isContentIntegrations ? (new ExternalIntegrations())->getFieldContainers() : [],
            'contentFieldContainerGuideUrl' => 'https://github.com/solspace/craft-freeform/blob/v5/packages/plugin/src/Library/Integrations/README.md#matrix-neo-and-content-block-fields',
            'externalIntegrationIconUrls' => $integrationIconUrls,
            'externalIntegrationDefaultIconSvg' => $isContentIntegrations ? (new ExternalIntegrations())->getDefaultIconSvg() : '',
        ];
    }

    /**
     * @return array<string, null|string>
     */
    private static function softIntegrationIconUrls(): array
    {
        $iconsRoot = \dirname(__DIR__).'/Integrations/assets';
        $urls = [];
        foreach (array_keys(ExternalIntegrations::DEFINITIONS + ExternalIntegrations::FIELD_CONTAINERS) as $id) {
            $urls[$id] = ResourceUrlHelper::publishedUrl($iconsRoot.'/plugins/'.$id.'.svg', true);
        }

        return $urls;
    }
}
