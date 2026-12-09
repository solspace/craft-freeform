<?php

namespace Solspace\Freeform\Library\Resources;

/**
 * Craft 6 asset definition replacing former Yii EmptyStateBundle.
 */
final class EmptyStateLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return [];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/empty-state.css'];
    }
}
