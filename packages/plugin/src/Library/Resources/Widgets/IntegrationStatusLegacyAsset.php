<?php

namespace Solspace\Freeform\Library\Resources\Widgets;

final class IntegrationStatusLegacyAsset extends DashboardLegacyAsset
{
    public array $depends = [];

    protected function stylesheets(): array
    {
        return [...parent::stylesheets(), 'css/cp/widgets/integration-status.css'];
    }
}
