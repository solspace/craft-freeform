<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;

class m261226_140000_RenameMcpConfirmationSetting extends Migration
{
    public function safeUp(): bool
    {
        $config = \Craft::$app->getProjectConfig();
        if ($config->readOnly || $config->getIsApplyingExternalChanges()) {
            return true;
        }

        $path = 'plugins.freeform.settings';
        $settings = $config->get($path);
        if (!\is_array($settings) || !\array_key_exists('requireMcpDestructiveConfirmation', $settings)) {
            return true;
        }

        if (!\array_key_exists('allowMcpDestructiveActionsWithoutConfirmation', $settings)) {
            $settings['allowMcpDestructiveActionsWithoutConfirmation'] = false === $settings['requireMcpDestructiveConfirmation'];
        }
        unset($settings['requireMcpDestructiveConfirmation']);

        $config->set($path, $settings, 'Rename the Freeform MCP confirmation setting.');

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
