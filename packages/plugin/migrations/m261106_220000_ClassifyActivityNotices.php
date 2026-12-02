<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Activity\ActivityTable;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m261106_220000_ClassifyActivityNotices extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if ($this->db->tableExists(ActivityTable::TABLE)) {
            $this->update(ActivityTable::TABLE, ['level' => 'notice'], ['event' => ['validation', 'spam'], 'level' => 'warning'], [], false);
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
