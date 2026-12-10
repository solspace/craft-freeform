<?php

namespace Solspace\Freeform\Resources\Bundles;

use CraftCms\Cms\View\LegacyAssets\CpAsset;
use CraftCms\Cms\View\LegacyAssets\JqueryAsset;
use CraftCms\Cms\View\LegacyAssets\SelectizeAsset;
use Solspace\Freeform\Library\Resources\AbstractFreeformLegacyAsset;

final class FormMergeBundle extends AbstractFreeformLegacyAsset
{
    public array $depends = [CpAsset::class, JqueryAsset::class, SelectizeAsset::class];

    protected function scripts(): array
    {
        return ['js/scripts/cp/export/form-merge.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/export/form-merge.css'];
    }
}
