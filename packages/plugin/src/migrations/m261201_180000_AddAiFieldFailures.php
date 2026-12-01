<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\AI\AiFieldFailures;
use Solspace\Freeform\Library\Migrations\StreamlinedInstallMigration;

class m261201_180000_AddAiFieldFailures extends StreamlinedInstallMigration
{
    protected function defineTableData(): array
    {
        return [AiFieldFailures::definition($this)];
    }
}
