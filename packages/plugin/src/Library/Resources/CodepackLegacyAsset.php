<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\CodepackBundle;

/**
 * Craft 6 asset definition replacing {@see CodepackBundle}.
 */
final class CodepackLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/code-pack/index.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/code-pack/code-pack.css'];
    }
}
