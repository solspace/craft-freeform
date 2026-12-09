<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\FormRecord;

class m261123_225500_AllowFormsTrash extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if (!$this->db->columnExists(FormRecord::TABLE, 'dateTrashed')) {
            $this->addColumn(FormRecord::TABLE, 'dateTrashed', $this->dateTime()->null());
        }
        if (!$this->db->columnExists(FormRecord::TABLE, 'trashedFromMerge')) {
            $this->addColumn(FormRecord::TABLE, 'trashedFromMerge', $this->boolean()->notNull()->defaultValue(false));
        }
        if ($this->db->columnExists(FormRecord::TABLE, 'dateMergeTrashed')) {
            DB::table(SoftSchema::softName(FormRecord::TABLE))
                ->whereNotNull('dateMergeTrashed')
                ->update(['dateTrashed' => DB::raw(SoftSchema::quoteColumn('dateMergeTrashed')), 'trashedFromMerge' => true])
            ;
            $this->dropColumn(FormRecord::TABLE, 'dateMergeTrashed');
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
