<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\SettingsBundle;

/**
 * Craft 6 asset definition replacing {@see SettingsBundle}.
 */
final class SettingsLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/settings/index.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/settings/settings.css', 'css/cp/color-picker/color-picker.css'];
    }
}
