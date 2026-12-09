<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\SubmissionReplyRecord;

class m261202_180000_AddSubmissionReplyRetention extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if (!$this->db->columnExists(Submission::TABLE, 'hasPurgedReplies')) {
            $this->addColumn(Submission::TABLE, 'hasPurgedReplies', $this->boolean()->notNull()->defaultValue(false));
        }

        $this->createIndexIfMissing(SubmissionReplyRecord::tableName(), ['status', 'sentAt', 'id']);

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
