<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Records\SubmissionReplyRecord;

class m261201_160000_AddSubmissionReplySender extends Migration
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
