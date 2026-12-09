<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

/**
 * m230712_120518_RemoveIntegrationsQueueMailingListFieldIndex migration.
 */
class m230712_120518_RemoveIntegrationsQueueMailingListFieldIndex extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $foreignKeys = SoftSchema::foreignKeys('{{%freeform_integrations_queue}}');
        foreach ($foreignKeys as $key) {
            if ('freeform_integrations_queue_id_fk' === $key['name']) {
                $this->dropForeignKey(
                    'freeform_integrations_queue_id_fk',
                    '{{%freeform_integrations_queue}}'
                );
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->addForeignKey(
            null,
            '{{%freeform_integrations_queue}}',
            'id',
            '{{%freeform_mailing_list_fields}}',
            'id',
            'CASCADE'
        );

        return true;
    }
}
