<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

/**
 * m240405_151009_MigrateEntryIntegrations migration.
 */
class m240405_151009_MigrateEntryIntegrations extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        return true;
    }

    public function safeDown(): bool
    {
        echo "m240405_151009_MigrateEntryIntegrations cannot be reverted.\n";

        return false;
    }
}
