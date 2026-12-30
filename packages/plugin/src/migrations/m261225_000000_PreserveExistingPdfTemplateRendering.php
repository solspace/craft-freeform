<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Records\PdfTemplateRecord;

class m261225_000000_PreserveExistingPdfTemplateRendering extends Migration
{
    public function safeUp(): bool
    {
        $templates = PdfTemplateRecord::find()
            ->select(['id', 'fileName', 'body'])
            ->where(['advancedTwigFingerprint' => null])
            ->each(db: $this->db)
        ;

        foreach ($templates as $template) {
            $template->setAdvancedTwigApproval(true);
            $this->db->createCommand()->update(
                PdfTemplateRecord::TABLE,
                ['advancedTwigFingerprint' => $template->getAttribute('advancedTwigFingerprint')],
                ['id' => $template->id, 'advancedTwigFingerprint' => null],
            )->execute();
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
