<?php

namespace Solspace\Freeform\Library\Resources\Widgets;

/**
 * Craft 6 asset definition replacing former Yii Widgets\Dashboard\RecentBundle.
 */
final class RecentLegacyAsset extends DashboardLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/widgets/recent.js'];
    }
}
