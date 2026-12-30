<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Records\IntegrationRecord;

class m261226_143000_PreserveExistingSlackTwig extends Migration
{
    public function safeUp(): bool
    {
        $table = IntegrationRecord::TABLE;
        $column = 'allowAdvancedSlackTwig';
        $schema = $this->db->getTableSchema($table, true)?->getColumn($column);
        if ($schema && !$schema->allowNull) {
            return true;
        }
        if (!$schema) {
            $this->addColumn($table, $column, $this->boolean());
        }

        // NULL identifies rows that still need migrating if an upgrade is resumed.
        $this->update($table, [$column => true], ['class' => Slack::class, $column => null]);
        $this->update($table, [$column => false], [$column => null]);
        $this->alterColumn($table, $column, $this->boolean()->notNull()->defaultValue(false));

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
