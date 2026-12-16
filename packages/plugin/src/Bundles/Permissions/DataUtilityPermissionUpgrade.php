<?php

namespace Solspace\Freeform\Bundles\Permissions;

use craft\events\ConfigEvent;
use Solspace\Freeform\Freeform;

final class DataUtilityPermissionUpgrade
{
    public const LEGACY = 'freeform-pro-exportdatautilityaccess';

    /** @return list<string> */
    public static function replacements(): array
    {
        return array_map('strtolower', [
            Freeform::PERMISSION_DATA_IMPORT,
            Freeform::PERMISSION_DATA_EXPORT,
            Freeform::PERMISSION_FORM_MERGE,
        ]);
    }

    /** @param list<string> $permissions */
    public static function expand(array $permissions): array
    {
        if (!\in_array(self::LEGACY, array_map('strtolower', $permissions), true)) {
            return $permissions;
        }

        $result = [];
        foreach ($permissions as $permission) {
            $name = strtolower($permission);
            if (self::LEGACY === $name) {
                continue;
            }

            $result[$name] = $permission;
        }

        foreach (self::replacements() as $name) {
            $result[$name] = $name;
        }

        return array_values($result);
    }

    public static function applyGroupConfig(ConfigEvent $event): void
    {
        $permissions = $event->newValue ?? [];
        $expanded = self::expand($permissions);
        if ($expanded === $permissions) {
            return;
        }

        // Deployments can apply older group YAML after the plugin migration.
        // Normalize the incoming grant without changing read-only project config.
        $normalized = clone $event;
        $normalized->newValue = $expanded;
        \Craft::$app->getUserPermissions()->handleChangedGroupPermissions($normalized);
    }
}
