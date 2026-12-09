<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\ColorPickerBundle;

/**
 * Craft 6 asset definition replacing {@see ColorPickerBundle}.
 */
final class ColorPickerLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return [];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/color-picker/color-picker.css'];
    }
}
