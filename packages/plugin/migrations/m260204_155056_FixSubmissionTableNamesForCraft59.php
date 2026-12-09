<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\Cms;
use Solspace\Freeform\Form\Managers\ContentFixManager;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m260204_155056_FixSubmissionTableNamesForCraft59 extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $manager = new ContentFixManager();

        $manager->onNotFound = static function ($table) {
            echo "Could not find form handle for submission table {$table}\n";
        };

        $manager->onRename = static function ($table, $oldTable, $newTable) {
            echo "Renaming table {$oldTable} to {$newTable}\n";
        };

        $manager->fixTableNames();

        return true;
    }

    public function safeDown(): bool
    {
        echo "m260204_155056_FixSubmissionTableNamesForCraft59 cannot be reverted.\n";

        return true;
    }
}
