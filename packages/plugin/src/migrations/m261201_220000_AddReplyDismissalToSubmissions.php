<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Elements\Submission;

class m261201_220000_AddReplyDismissalToSubmissions extends Migration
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
