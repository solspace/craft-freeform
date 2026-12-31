<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\DiagnosticsBundle;

/**
 * Craft 6 asset definition replacing {@see DiagnosticsBundle}.
 */
final class DiagnosticsLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/settings/diagnostics.js', 'js/scripts/cp/settings/security-checkup.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/settings/diagnostics.css'];
    }
}
