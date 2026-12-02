<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\SubmissionIndexBundle;

/**
 * Craft 6 asset definition replacing {@see SubmissionIndexBundle}.
 */
final class SubmissionIndexLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/submissions/native-index.js'];
    }

    protected function stylesheets(): array
    {
        return [
            'css/cp/submissions/charts-explorer.css',
            'css/cp/submissions/index.css',
        ];
    }
}
