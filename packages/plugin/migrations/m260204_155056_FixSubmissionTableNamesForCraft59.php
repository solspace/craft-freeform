<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\Cms;
use Solspace\Freeform\Form\Managers\ContentFixManager;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m260204_155056_FixSubmissionTableNamesForCraft59 extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $craftVersion = Cms::version();

        $runForCraft4 = version_compare($craftVersion, '4.17.0', '>=') && version_compare($craftVersion, '5.0.0', '<');
        $runForCraft5 = version_compare($craftVersion, '5.9.0', '>=');

        if (!($runForCraft4 || $runForCraft5)) {
            return true;
        }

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
