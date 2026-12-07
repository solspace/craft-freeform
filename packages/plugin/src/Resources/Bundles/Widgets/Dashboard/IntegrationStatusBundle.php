<?php

namespace Solspace\Freeform\Resources\Bundles\Widgets\Dashboard;

class IntegrationStatusBundle extends DashboardBundle
{
    public function getStylesheets(): array
    {
        return array_merge(parent::getStylesheets(), ['css/cp/widgets/integration-status.css']);
    }
}
