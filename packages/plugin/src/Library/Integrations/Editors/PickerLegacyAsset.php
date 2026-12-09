<?php

namespace Solspace\Freeform\Library\Integrations\Editors;

use CraftCms\Cms\View\Enums\Position;
use CraftCms\Cms\View\HtmlStack;
use CraftCms\Cms\View\LegacyAssets\CpAsset;
use CraftCms\Cms\View\LegacyAssets\LegacyAssetInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Integrations\ExternalIntegrations;
use Solspace\Freeform\Library\Integrations\Links\FormLinkProvider;

/**
 * Craft 6 asset definition replacing the former Yii {@see PickerAsset}.
 */
final class PickerLegacyAsset implements LegacyAssetInterface
{
    public array $depends = [
        CpAsset::class,
    ];

    public function register(HtmlStack $htmlStack): void
    {
        $root = __DIR__.'/assets';

        $css = ResourceUrlHelper::publishedUrl($root.'/editors.css', true);
        if ($css) {
            $htmlStack->cssFile($css);
        }

        $js = ResourceUrlHelper::publishedUrl($root.'/picker.js', true);
        if ($js) {
            $htmlStack->jsFile($js);
        }

        $htmlStack->jsWithVars(
            static fn ($options) => "window.FreeformEditorForms = {$options};",
            [app(FormLinkProvider::class)->getOptions()],
            Position::BodyEnd,
        );

        $integrations = new ExternalIntegrations();
        $htmlStack->jsWithVars(
            static fn ($settings) => "window.FreeformEditorSettings = {$settings};",
            [[
                'icon' => $integrations->getIconSvg(),
                'labels' => [
                    'title' => Freeform::t('Freeform Form'),
                    'prompt' => Freeform::t('Select a form'),
                    'unavailable' => Freeform::t('Unavailable form'),
                    'cancel' => Freeform::t('Cancel'),
                    'select' => Freeform::t('Select'),
                ],
                'enabled' => array_combine(
                    array_keys(ExternalIntegrations::DEFINITIONS),
                    array_map(
                        static fn ($id) => $integrations->isEnabled($id),
                        array_keys(ExternalIntegrations::DEFINITIONS),
                    ),
                ),
            ]],
            Position::BodyEnd,
        );
    }
}
