<?php

namespace Solspace\Freeform\Bundles\Permissions;

use CraftCms\Cms\ProjectConfig\Events\ConfigEvent;
use CraftCms\Cms\Support\Facades\UserPermissions;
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
        $permissions = \is_array($event->newValue) ? array_values(array_filter($event->newValue, is_string(...))) : [];
        $expanded = self::expand($permissions);
        if ($permissions !== $expanded) {
            $normalized = clone $event;
            $normalized->newValue = $expanded;
            UserPermissions::handleChangedGroupPermissions($normalized);
        }
    }
}
