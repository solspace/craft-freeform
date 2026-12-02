<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\NotificationIndexBundle;

/**
 * Craft 6 asset definition replacing {@see NotificationIndexBundle}.
 */
final class NotificationIndexLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/notifications/index.js'];
    }

    protected function stylesheets(): array
    {
        return [
            'css/shared/fonts.css',
            'css/cp/notifications/index.css',
        ];
    }
}
