<?php

namespace Solspace\Freeform\Resources\Bundles;

use Solspace\Freeform\Library\Resources\AbstractFreeformLegacyAsset;

final class FormMergeBundle extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/export/form-merge.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/export/form-merge.css'];
    }
}
