<?php

namespace Solspace\Freeform\Library\Resources\Widgets;

/**
 * Craft 6 asset definition replacing former Yii Widgets\Dashboard\ActivityHealthBundle.
 */
final class ActivityHealthLegacyAsset extends DashboardLegacyAsset
{
    public array $depends = [];

    protected function stylesheets(): array
    {
        return array_merge(parent::stylesheets(), ['css/cp/widgets/activity-health.css']);
    }
}
