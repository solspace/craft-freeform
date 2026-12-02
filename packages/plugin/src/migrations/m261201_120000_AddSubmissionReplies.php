<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\StreamlinedInstallMigration;
use Solspace\Freeform\Library\Submissions\SubmissionReplyTable;

class m261201_120000_AddSubmissionReplies extends StreamlinedInstallMigration
{
    protected function defineTableData(): array
    {
        return [SubmissionReplyTable::definition($this)];
    }
}
