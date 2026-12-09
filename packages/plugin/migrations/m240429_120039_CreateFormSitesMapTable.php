<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Library\Migrations\ForeignKey;

class m240429_120039_CreateFormSitesMapTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $this->createTable(
            '{{%freeform_forms_sites}}',
            [
                'id' => $this->primaryKey(),
                'formId' => $this->integer()->notNull(),
                'siteId' => $this->integer()->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]
        );

        $this->createIndex(
            null,
            '{{%freeform_forms_sites}}',
            ['siteId', 'formId'],
            true
        );

        $this->addForeignKey(
            null,
            '{{%freeform_forms_sites}}',
            'formId',
            '{{%freeform_forms}}',
            'id',
            ForeignKey::CASCADE,
            ForeignKey::CASCADE
        );

        $this->addForeignKey(
            null,
            '{{%freeform_forms_sites}}',
            'siteId',
            '{{%sites}}',
            'id',
            ForeignKey::CASCADE,
            ForeignKey::CASCADE
        );

        $formIds = DB::table('freeform_forms')
            ->pluck('id')->all()
        ;

        $siteIds = DB::table('sites')
            ->pluck('id')->all()
        ;

        foreach ($formIds as $formId) {
            foreach ($siteIds as $siteId) {
                $this->insert(
                    '{{%freeform_forms_sites}}',
                    ['formId' => $formId, 'siteId' => $siteId]
                );
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropAllForeignKeysToTable('{{%freeform_forms_sites}}');
        $this->dropTable('{{%freeform_forms_sites}}');

        return true;
    }
}
