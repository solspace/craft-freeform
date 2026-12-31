<?php

namespace Solspace\Freeform\Library\Resources;

final class SecurityCheckupLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return ['js/scripts/cp/settings/security-checkup.js'];
    }

    protected function stylesheets(): array
    {
        return ['css/shared/scan-feedback.css'];
    }
}
