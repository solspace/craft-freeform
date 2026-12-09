<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;

class m260807_145446_BackfillEmptyFormSitesMap extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $mapTable = FormSiteRecord::TABLE;
        if (!$this->db->tableExists($mapTable)) {
            return true;
        }

        $formIds = DB::table(SoftSchema::softName(FormRecord::TABLE))
            ->pluck('id')
            ->all()
        ;

        $siteIds = DB::table('sites')
            ->pluck('id')
            ->all()
        ;

        if (!$formIds || !$siteIds) {
            return true;
        }

        $mappedFormIds = DB::table(SoftSchema::softName($mapTable))
            ->distinct()
            ->pluck('formId')
            ->all()
        ;

        $mappedFormIds = array_flip(array_map('intval', $mappedFormIds));

        foreach ($formIds as $formId) {
            if (isset($mappedFormIds[(int) $formId])) {
                continue;
            }

            foreach ($siteIds as $siteId) {
                $this->insert(
                    $mapTable,
                    [
                        'formId' => $formId,
                        'siteId' => $siteId,
                    ],
                );
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        return true;
    }
}
