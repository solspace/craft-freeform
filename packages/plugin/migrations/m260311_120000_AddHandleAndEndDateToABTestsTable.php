<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m260311_120000_AddHandleAndEndDateToABTestsTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $table = '{{%freeform_ab_tests}}';
        if (!$this->db->tableExists($table)) {
            return true;
        }

        if (!$this->db->columnExists($table, 'endDate')) {
            $this->addColumn($table, 'endDate', $this->dateTime()->null()->after('startDate'));
        }

        if (!$this->db->columnExists($table, 'handle')) {
            $this->addColumn($table, 'handle', $this->string(255)->after('name'));

            $data = DB::table('freeform_ab_tests')
                ->select(['name', 'id'])
                ->get()
            ;

            foreach ($data as $row) {
                $this->update(
                    '{{%freeform_ab_tests}}',
                    ['handle' => StringHelper::toHandle((string) $row->name)],
                    ['id' => $row->id]
                );
            }

            $this->alterColumn('{{%freeform_ab_tests}}', 'handle', $this->string(255)->notNull()->after('name'));
            $this->createIndex(
                'idx_ab_tests_handle',
                '{{%freeform_ab_tests}}',
                ['handle'],
                true,
            );
        }

        return true;
    }

    public function safeDown(): bool
    {
        $table = '{{%freeform_ab_tests}}';
        if (!$this->db->tableExists($table)) {
            return true;
        }

        if ($this->db->columnExists($table, 'endDate')) {
            $this->dropColumn($table, 'endDate');
        }

        if ($this->db->columnExists($table, 'handle')) {
            $this->dropIndex('idx_ab_tests_handle', '{{%freeform_ab_tests}}');
            $this->dropColumn($table, 'handle');
        }

        return true;
    }
}
