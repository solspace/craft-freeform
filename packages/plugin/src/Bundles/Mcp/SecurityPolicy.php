<?php

namespace Solspace\Freeform\Bundles\Mcp;

use craft\db\Query;
use craft\db\Table;
use craft\services\ProjectConfig;
use yii\db\Exception;

final class SecurityPolicy
{
    public const ALLOW_WITHOUT_CONFIRMATION = 'allowMcpDestructiveActionsWithoutConfirmation';
    public const ALLOW_SUBMISSION_VALUES = 'allowMcpSubmissionValues';

    private const LEGACY_CONFIRMATION = 'requireMcpDestructiveConfirmation';

    public static function requiresDestructiveConfirmation(): bool
    {
        return !self::read(self::ALLOW_WITHOUT_CONFIRMATION);
    }

    public static function allowsSubmissionValues(): bool
    {
        return self::read(self::ALLOW_SUBMISSION_VALUES);
    }

    public static function getConfigOverrides(): array
    {
        $config = \Craft::$app->getConfig()->getConfigFromFile('freeform');
        if (!\is_array($config)) {
            return [];
        }

        $overrides = [];
        foreach ([self::ALLOW_WITHOUT_CONFIRMATION, self::ALLOW_SUBMISSION_VALUES] as $setting) {
            if (\array_key_exists($setting, $config)) {
                $overrides[$setting] = true === $config[$setting];
            }
        }

        if (!\array_key_exists(self::ALLOW_WITHOUT_CONFIRMATION, $overrides) && \array_key_exists(self::LEGACY_CONFIRMATION, $config)) {
            $overrides[self::ALLOW_WITHOUT_CONFIRMATION] = false === $config[self::LEGACY_CONFIRMATION];
        }

        return $overrides;
    }

    private static function read(string $setting): bool
    {
        $overrides = self::getConfigOverrides();
        if (\array_key_exists($setting, $overrides)) {
            return $overrides[$setting];
        }

        $prefix = ProjectConfig::PATH_PLUGINS.'.freeform.settings.';
        $path = $prefix.$setting;
        $legacyPath = $prefix.self::LEGACY_CONFIRMATION;
        $paths = self::ALLOW_WITHOUT_CONFIRMATION === $setting ? [$path, $legacyPath] : [$path];

        // Craft caches the plugin model and applied project config in long-running MCP servers.
        // Read applied settings from the primary database so changes take effect between calls.
        try {
            $values = \Craft::$app->getDb()->useMaster(static fn ($db) => (new Query())
                ->select(['value', 'path'])
                ->from(Table::PROJECTCONFIG)
                ->where(['path' => $paths])
                ->indexBy('path')
                ->noCache()
                ->column($db));
        } catch (Exception) {
            \Craft::warning('Could not read the saved Freeform MCP security setting. Using the restricted default.', __METHOD__);

            return false;
        }

        if (\array_key_exists($path, $values)) {
            return 'true' === $values[$path];
        }

        return self::ALLOW_WITHOUT_CONFIRMATION === $setting && 'false' === ($values[$legacyPath] ?? null);
    }
}
