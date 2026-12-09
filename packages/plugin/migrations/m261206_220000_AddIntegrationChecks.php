<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\StreamlinedInstallMigration;
use Solspace\Freeform\Services\Integrations\ConnectionCheckStatus;

class m261206_220000_AddIntegrationChecks extends StreamlinedInstallMigration
{
    protected function defineTableData(): array
    {
        return [ConnectionCheckStatus::definition($this)];
    }
}
