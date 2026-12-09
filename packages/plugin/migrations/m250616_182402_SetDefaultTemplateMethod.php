<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Support\Facades\ProjectConfig;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m250616_182402_SetDefaultTemplateMethod extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if (!Cms::config()->allowAdminChanges) {
            return true;
        }

        ProjectConfig::set(
            'plugins.freeform.settings.emailTemplateMethod',
            'global'
        );

        return true;
    }

    public function safeDown(): bool
    {
        return true;
    }
}
