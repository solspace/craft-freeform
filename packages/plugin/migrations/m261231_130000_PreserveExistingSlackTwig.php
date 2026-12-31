<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\IntegrationRecord;

class m261231_130000_PreserveExistingSlackTwig extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $table = IntegrationRecord::TABLE;
        $column = Slack::ADVANCED_TWIG;
        if (!$this->db->columnExists($table, $column)) {
            $this->addColumn($table, $column, $this->boolean());
        }

        $query = DB::table(SoftSchema::softName($table))->whereNull($column);
        (clone $query)->where('class', Slack::class)->update([$column => true]);
        $query->update([$column => false]);
        $this->alterColumn($table, $column, $this->boolean()->notNull()->defaultValue(false));

        return true;
    }
}
