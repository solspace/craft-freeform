<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\SettingsCardsBundle;

/**
 * Craft 6 asset definition replacing {@see SettingsCardsBundle}.
 */
final class SettingsCardsLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/settings-cards/index.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/settings-cards/settings-cards.css'];
    }
}
