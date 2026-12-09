<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m250729_114837_AddIntegrationPermissionsToExistingUsers extends Craft6SchemaMigration
{
    private const PERMISSIONS_TABLE = '{{%userpermissions}}';
    private const GROUPS_TABLE = '{{%userpermissions_usergroups}}';
    private const USERS_TABLE = '{{%userpermissions_users}}';

    public function safeUp(): bool
    {
        $settingsPermission = 'freeform-settingsaccess';
        $integrationPermissions = [
            'freeform-integrationsaccess',
            'freeform-integrationsmanage',
        ];

        // Fetch permission IDs
        $permissions = DB::table(SoftSchema::softName(self::PERMISSIONS_TABLE))
            ->whereIn('name', [...$integrationPermissions, $settingsPermission])
            ->pluck('id', 'name')->all()
        ;

        $integrationIds = [];
        foreach ($integrationPermissions as $permission) {
            if (!isset($permissions[$permission])) {
                $this->insert(self::PERMISSIONS_TABLE, ['name' => $permission]);
                $permissions[$permission] = DB::table(SoftSchema::softName(self::PERMISSIONS_TABLE))->where('name', $permission)->value('id');
            }

            $integrationIds[] = $permissions[$permission];
        }

        // Find permissionId for settings access
        $settingsId = $permissions[$settingsPermission] ?? null;
        if (!$settingsId) {
            // If settings permission doesn't exist, nothing to do
            return true;
        }

        // Add to user groups
        $groupIds = DB::table(SoftSchema::softName(self::GROUPS_TABLE))
            ->where(['permissionId' => $settingsId])
            ->pluck('groupId')->all()
        ;

        foreach ($groupIds as $groupId) {
            foreach ($integrationIds as $integrationId) {
                $exists = DB::table(SoftSchema::softName(self::GROUPS_TABLE))
                    ->where(['groupId' => $groupId, 'permissionId' => $integrationId])
                    ->exists()
                ;

                if (!$exists) {
                    $this->insert(
                        self::GROUPS_TABLE,
                        ['groupId' => $groupId, 'permissionId' => $integrationId]
                    );
                }
            }
        }

        // Add to users
        $userIds = DB::table(SoftSchema::softName(self::USERS_TABLE))
            ->where(['permissionId' => $settingsId])
            ->pluck('userId')->all()
        ;

        foreach ($userIds as $userId) {
            foreach ($integrationIds as $integrationId) {
                $exists = DB::table(SoftSchema::softName(self::USERS_TABLE))
                    ->where(['userId' => $userId, 'permissionId' => $integrationId])
                    ->exists()
                ;

                if (!$exists) {
                    $this->insert(
                        self::USERS_TABLE,
                        ['userId' => $userId, 'permissionId' => $integrationId]
                    );
                }
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m250729_114837_AddIntegrationPermissionsToExistingUsers cannot be reverted.\n";

        return false;
    }
}
