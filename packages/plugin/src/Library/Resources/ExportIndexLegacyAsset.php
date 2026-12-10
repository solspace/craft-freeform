<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\ExportIndexBundle;

/**
 * Craft 6 asset definition replacing {@see ExportIndexBundle}.
 */
final class ExportIndexLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/notifications/index.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/export/index.css'];
    }
}
