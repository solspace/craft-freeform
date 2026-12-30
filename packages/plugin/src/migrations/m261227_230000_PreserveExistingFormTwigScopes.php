<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Records\FormRecord;

class m261227_230000_PreserveExistingFormTwigScopes extends Migration
{
    public function safeUp(): bool
    {
        $table = FormRecord::TABLE;
        $column = FormTwigScope::COLUMN;
        if (!$this->db->columnExists($table, $column)) {
            $this->addColumn($table, $column, $this->smallInteger());
        }

        $this->update($table, [$column => FormTwigScope::EXISTING_SCOPES], [$column => null], [], false);
        $this->alterColumn($table, $column, $this->smallInteger()->notNull()->defaultValue(0));

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
