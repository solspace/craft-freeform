<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\Rules\RuleConditionRecord;

class m260629_124043_FixRuleConditionUids extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $table = RuleConditionRecord::TABLE;
        if (!$this->db->tableExists($table)) {
            return true;
        }

        $rows = DB::table(SoftSchema::softName($table))
            ->select(['id', 'uid'])
            ->orderBy('id')
            ->get()
        ;

        foreach ($rows as $row) {
            $uid = trim((string) ($row->uid ?? ''));

            // Skip valid UUIDs
            if (1 === preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uid)) {
                continue;
            }

            $this->update(
                $table,
                ['uid' => Str::uuid()->toString()],
                ['id' => $row->id],
                [],
                false
            );
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m260629_124043_FixRuleConditionUids cannot be reverted.\n";

        return false;
    }
}
