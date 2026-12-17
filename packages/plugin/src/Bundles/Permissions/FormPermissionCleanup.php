<?php

namespace Solspace\Freeform\Bundles\Permissions;

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Support\Facades\UserPermissions;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;

final class FormPermissionCleanup
{
    public static function revoke(int $formId): void
    {
        $names = array_map(
            static fn (string $permission): string => strtolower(PermissionHelper::prepareNestedPermission($permission, $formId)),
            [
                Freeform::PERMISSION_FORMS_MANAGE,
                Freeform::PERMISSION_SUBMISSIONS_READ,
                Freeform::PERMISSION_SUBMISSIONS_MANAGE,
            ],
        );

        // Craft stores group assignments in project config and rebuilds their database links from it.
        $projectConfig = app(ProjectConfig::class);
        if (!$projectConfig->readOnly) {
            foreach ($projectConfig->get('users.groups') ?? [] as $uid => $group) {
                $permissions = $group['permissions'] ?? [];
                $remaining = array_filter(
                    $permissions,
                    static fn (string $permission): bool => !\in_array(strtolower($permission), $names, true),
                );
                if ($remaining !== $permissions) {
                    $projectConfig->set("users.groups.{$uid}.permissions", array_values($remaining));
                }
            }
        }

        // Both the user and group links cascade when their permission is deleted.
        DB::table(Table::USERPERMISSIONS)->whereIn('name', $names)->delete();
        UserPermissions::reset();
    }
}
