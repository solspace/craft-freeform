<?php

namespace Solspace\Freeform\Library\Resources\Widgets;

/**
 * Craft 6 asset definition replacing former Yii Widgets\Dashboard\ChartsBundle.
 */
final class ChartsLegacyAsset extends DashboardLegacyAsset
{
    public array $depends = [];

    protected function scripts(): array
    {
        return ['js/scripts/cp/widgets/charts.js'];
    }
}
