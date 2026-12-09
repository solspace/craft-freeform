<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m250121_163956_UpdateEmailMarketingFieldOptionsColumnType extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if (!$this->db->columnExists('{{%freeform_email_marketing_fields}}', 'options')) {
            return true;
        }

        $this->alterColumn(
            '{{%freeform_email_marketing_fields}}',
            'options',
            $this->longText()
        );

        return true;
    }

    public function safeDown(): bool
    {
        $this->alterColumn(
            '{{%freeform_email_marketing_fields}}',
            'options',
            $this->json()
        );

        return true;
    }
}
