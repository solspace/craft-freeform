<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\SubmissionEditBundle;

/**
 * Craft 6 asset definition replacing {@see SubmissionEditBundle}.
 */
final class SubmissionEditLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return [
            'js/scripts/cp/submissions/index.js',
            'js/scripts/front-end/plugin/freeform.js',
        ];
    }

    protected function stylesheets(): array
    {
        return [
            'css/shared/fonts.css',
            'css/front-end/plugin/freeform.css',
            'css/cp/submissions/edit.css',
        ];
    }
}
