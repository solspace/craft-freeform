<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\ExportButtonBundle;

/**
 * Craft 6 asset definition replacing {@see ExportButtonBundle}.
 * Craft 6 index mounts Quick Export from {@see SubmissionIndexLegacyAsset} / native-index.js.
 */
final class ExportButtonLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return [];
    }

    protected function stylesheets(): array
    {
        return [];
    }
}
