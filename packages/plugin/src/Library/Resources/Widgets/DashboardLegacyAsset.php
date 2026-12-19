<?php

namespace Solspace\Freeform\Library\Resources\Widgets;

use Solspace\Freeform\Library\Resources\AbstractFreeformLegacyAsset;

/**
 * Craft 6 asset definition replacing former Yii Widgets\Dashboard\DashboardBundle.
 */
class DashboardLegacyAsset extends AbstractFreeformLegacyAsset
{
    public array $depends = [];

    protected function scripts(): array
    {
        return [];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/widgets/dashboard.css', 'css/cp/widgets/disclosure-select.css'];
    }
}
