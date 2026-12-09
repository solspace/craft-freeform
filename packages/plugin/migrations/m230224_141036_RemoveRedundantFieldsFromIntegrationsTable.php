<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m230224_141036_RemoveRedundantFieldsFromIntegrationsTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $this->dropColumn('{{%freeform_integrations}}', 'accessToken');
        $this->dropColumn('{{%freeform_integrations}}', 'forceUpdate');

        return true;
    }

    public function safeDown(): bool
    {
        echo "m230224_141036_RemoveRedundantFieldsFromIntegrationsTable cannot be reverted.\n";

        return false;
    }
}
