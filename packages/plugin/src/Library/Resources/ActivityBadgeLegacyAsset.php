<?php

namespace Solspace\Freeform\Library\Resources;

/**
 * Craft 6 asset definition replacing former Yii ActivityBadgeBundle.
 */
final class ActivityBadgeLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/activity/badge.js'];
    }

    protected function stylesheets(): array
    {
        return [];
    }
}
