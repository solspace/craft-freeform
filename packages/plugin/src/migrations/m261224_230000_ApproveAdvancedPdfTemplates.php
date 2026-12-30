<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Records\PdfTemplateRecord;

class m261224_230000_ApproveAdvancedPdfTemplates extends Migration
{
    public function safeUp(): bool
    {
        $table = PdfTemplateRecord::TABLE;
        if (!$this->db->columnExists($table, 'advancedTwigFingerprint')) {
            $this->addColumn($table, 'advancedTwigFingerprint', $this->string(64));
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
