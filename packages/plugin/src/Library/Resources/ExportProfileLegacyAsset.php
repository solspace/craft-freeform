<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\ExportProfileBundle;

/**
 * Craft 6 asset definition replacing {@see ExportProfileBundle}.
 */
final class ExportProfileLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/export-profiles/export-profile.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/export/date-picker.css'];
    }
}
