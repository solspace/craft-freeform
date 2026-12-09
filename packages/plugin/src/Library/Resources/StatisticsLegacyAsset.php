<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\StatisticsBundle;

/**
 * Craft 6 asset definition replacing {@see StatisticsBundle}.
 */
final class StatisticsLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return [];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/main.css'];
    }
}
