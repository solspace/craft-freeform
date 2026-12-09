<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m240507_073204_DropStatusDefaultColumn extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $this->dropColumn('{{%freeform_statuses}}', 'isDefault');

        return true;
    }

    public function safeDown(): bool
    {
        $this->addColumn('{{%freeform_statuses}}', 'isDefault', $this->boolean()->defaultValue(false));

        return true;
    }
}
