<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

/**
 * m240116_175149_RenameIntegrationTableColumns migration.
 */
class m230224_141037_RenameIntegrationTableColumns extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $this->renameColumn('{{%freeform_integrations}}', 'settings', 'metadata');
        $this->alterColumn('{{%freeform_integrations}}', 'metadata', $this->longText());

        return true;
    }

    public function safeDown(): bool
    {
        echo "m240116_175149_RenameIntegrationTableColumns cannot be reverted.\n";

        return false;
    }
}
