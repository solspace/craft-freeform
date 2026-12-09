<?php

namespace Solspace\Freeform\Library\Integrations\Editors;

use CraftCms\Cms\View\HtmlStack;
use CraftCms\Cms\View\LegacyAssets\LegacyAssetInterface;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;

/**
 * Craft 6 asset definition replacing the former Yii {@see VizyAsset}.
 *
 * Vizy field assets are already on the page when editing Vizy fields; only Freeform's
 * node script + {@see PickerLegacyAsset} are registered here.
 */
final class VizyLegacyAsset implements LegacyAssetInterface
{
    public array $depends = [
        PickerLegacyAsset::class,
    ];

    public function register(HtmlStack $htmlStack): void
    {
        $js = ResourceUrlHelper::publishedUrl(__DIR__.'/assets/vizy.js', true);
        if ($js) {
            $htmlStack->jsFile($js);
        }
    }
}
