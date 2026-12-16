<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Records\SavedFormRecord;

class m261215_190000_PreserveExistingSavedForms extends Migration
{
    public function safeUp(): bool
    {
        $table = SavedFormRecord::TABLE;
        if (!$this->db->getTableSchema($table, true)->getColumn('countsTowardSessionLimit')) {
            // Existing drafts retain NULL. The record marks new drafts when it inserts them.
            $this->addColumn($table, 'countsTowardSessionLimit', $this->boolean());
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropColumn(SavedFormRecord::TABLE, 'countsTowardSessionLimit');

        return true;
    }
}
