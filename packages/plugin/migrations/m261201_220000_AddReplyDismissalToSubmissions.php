<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m261201_220000_AddReplyDismissalToSubmissions extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if (!$this->db->columnExists(Submission::TABLE, 'replyDismissed')) {
            $this->addColumn(Submission::TABLE, 'replyDismissed', $this->boolean()->notNull()->defaultValue(false));
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
