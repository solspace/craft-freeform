<?php

namespace Solspace\Freeform\Library\Resources\Widgets;

use Solspace\Freeform\Library\Resources\AbstractFreeformLegacyAsset;

/**
 * Craft 6 asset definition replacing former Yii Widgets\Dashboard\FrameBundle.
 */
final class FrameLegacyAsset extends AbstractFreeformLegacyAsset
{
    public array $depends = [];

    protected function scripts(): array
    {
        return ['js/scripts/cp/widgets/frame.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/widgets/disclosure-select.css'];
    }
}
