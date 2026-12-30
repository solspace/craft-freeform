<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use craft\helpers\ProjectConfig as ProjectConfigHelper;
use craft\services\ProjectConfig;

class m261226_130000_RenameHtmlBlockTwigSetting extends Migration
{
    public function safeUp(): bool
    {
        $config = \Craft::$app->getProjectConfig();
        if ($config->readOnly || $config->getIsApplyingExternalChanges()) {
            return true;
        }

        $path = 'plugins.freeform.settings.defaults';
        $stored = $config->get($path);
        if (!\is_array($stored)) {
            return true;
        }

        $defaults = ProjectConfigHelper::unpackAssociativeArray($stored);
        if (!\array_key_exists('twigIsolation', $defaults)) {
            return true;
        }

        $defaults['allowAdvancedHtmlBlockTwig'] ??= !(bool) ($defaults['twigIsolation'] ?? true);
        unset($defaults['twigIsolation']);
        $config->set(
            $path,
            isset($stored[ProjectConfig::ASSOC_KEY]) ? ProjectConfigHelper::packAssociativeArray($defaults) : $defaults,
            'Rename the Freeform HTML block Twig setting.',
        );

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
