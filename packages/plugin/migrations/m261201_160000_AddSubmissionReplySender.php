<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\SubmissionReplyRecord;

class m261201_160000_AddSubmissionReplySender extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $table = SubmissionReplyRecord::tableName();
        if (!$this->db->columnExists($table, 'sentByUserId')) {
            $this->addColumn($table, 'sentByUserId', $this->integer());
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
