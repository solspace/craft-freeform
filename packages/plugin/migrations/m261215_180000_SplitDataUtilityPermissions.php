<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\Database\Migration;
use CraftCms\Cms\Database\Table;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Support\Facades\UserPermissions;
use CraftCms\Cms\User\Models\UserPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Solspace\Freeform\Bundles\Permissions\DataUtilityPermissionUpgrade;

class m261215_180000_SplitDataUtilityPermissions extends Migration
{
    public function up(): void
    {
        $legacyId = DB::table(Table::USERPERMISSIONS)->where('name', DataUtilityPermissionUpgrade::LEGACY)->value('id');
        if ($legacyId) {
            $assignments = [
                Table::USERPERMISSIONS_USERS => 'userId',
                Table::USERPERMISSIONS_USERGROUPS => 'groupId',
            ];

            foreach (DataUtilityPermissionUpgrade::replacements() as $name) {
                $permission = UserPermission::firstOrCreate(['name' => $name]);
                foreach ($assignments as $table => $ownerColumn) {
                    $owners = DB::table($table)->where('permissionId', $legacyId)->pluck($ownerColumn)->all();
                    $assigned = DB::table($table)->where('permissionId', $permission->id)->pluck($ownerColumn)->all();
                    foreach (array_chunk(array_diff($owners, $assigned), 500) as $chunk) {
                        $date = now();
                        DB::table($table)->insert(array_map(static fn ($owner) => [
                            'permissionId' => $permission->id,
                            $ownerColumn => $owner,
                            'dateCreated' => $date,
                            'dateUpdated' => $date,
                            'uid' => (string) Str::uuid(),
                        ], $chunk));
                    }
                }
            }

            foreach ($assignments as $table => $ownerColumn) {
                DB::table($table)->where('permissionId', $legacyId)->delete();
            }
        }

        $projectConfig = app(ProjectConfig::class);
        if (!$projectConfig->readOnly) {
            foreach ($projectConfig->get(ProjectConfig::PATH_USER_GROUPS) ?? [] as $uid => $group) {
                $permissions = $group['permissions'] ?? [];
                $expanded = DataUtilityPermissionUpgrade::expand($permissions);
                if ($expanded !== $permissions) {
                    $projectConfig->set(ProjectConfig::PATH_USER_GROUPS.'.'.$uid.'.permissions', $expanded);
                }
            }
        }

        UserPermissions::reset();
    }
}
