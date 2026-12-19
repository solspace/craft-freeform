<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m261219_150000_AddReplyDismissalAttribution extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if (!$this->db->columnExists(Submission::TABLE, 'replyDismissedBy')) {
            $this->addColumn(Submission::TABLE, 'replyDismissedBy', $this->string(255)->null());
        }
        if (!$this->db->columnExists(Submission::TABLE, 'replyDismissedByUserId')) {
            $this->addColumn(Submission::TABLE, 'replyDismissedByUserId', $this->integer()->null());
        }
        if (!$this->db->columnExists(Submission::TABLE, 'replyDismissedAt')) {
            $this->addColumn(Submission::TABLE, 'replyDismissedAt', $this->dateTime()->null());
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
