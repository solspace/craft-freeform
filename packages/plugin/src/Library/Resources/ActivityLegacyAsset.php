<?php

namespace Solspace\Freeform\Library\Resources;

/**
 * Craft 6 asset definition replacing the deleted Yii `Resources\Bundles\ActivityBundle`.
 */
final class ActivityLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return [
            'js/external/highlightjs@11.11.1/highlight.min.js',
            'js/external/highlightjs@11.11.1/json.min.js',
            'js/scripts/cp/activity/index.js',
        ];
    }

    protected function stylesheets(): array
    {
        return [
            'js/external/highlightjs@11.11.1/github.min.css',
            'css/cp/activity/activity.css',
        ];
    }
}
