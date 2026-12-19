<?php

namespace Solspace\Freeform\Library\Resources\Widgets;

use Solspace\Freeform\Library\Resources\AbstractFreeformLegacyAsset;

/**
 * Craft 6 asset definition replacing former Yii Widgets\QuickForm\QuickFormBundle.
 */
final class QuickFormLegacyAsset extends AbstractFreeformLegacyAsset
{
    public array $depends = [];

    protected function scripts(): array
    {
        return ['js/scripts/cp/widgets/quick-form.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/widgets/quick-form.css'];
    }
}
