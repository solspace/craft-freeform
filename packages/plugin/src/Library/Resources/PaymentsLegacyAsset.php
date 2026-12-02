<?php

namespace Solspace\Freeform\Library\Resources;

/**
 * Craft 6 asset definition replacing former Yii Pro PaymentsBundle asset.
 */
final class PaymentsLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return [];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/payments/index.css'];
    }
}
