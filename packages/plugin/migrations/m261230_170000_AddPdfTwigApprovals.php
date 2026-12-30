<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\PdfTemplateRecord;

class m261230_170000_AddPdfTwigApprovals extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $table = PdfTemplateRecord::TABLE;
        $column = 'advancedTwigFingerprint';
        if (!$this->db->columnExists($table, $column)) {
            // Mark rows present at upgrade time. The empty value makes the backfill retryable.
            $this->addColumn($table, $column, $this->string(64)->defaultValue(''));
        }

        $this->alterColumn($table, $column, $this->string(64));

        $rows = DB::table(SoftSchema::softName($table));
        foreach ((clone $rows)->where($column, '')->select('id', 'fileName', 'body')->lazyById() as $row) {
            (clone $rows)->where('id', $row->id)->where($column, '')->update([
                $column => PdfTemplateRecord::twigSourceFingerprint((string) $row->fileName, (string) $row->body),
            ]);
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
