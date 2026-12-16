<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use craft\db\Query;
use craft\db\Table;
use craft\services\ProjectConfig;
use Solspace\Freeform\Bundles\Permissions\DataUtilityPermissionUpgrade;

class m261215_180000_SplitDataUtilityPermissions extends Migration
{
    public function safeUp(): bool
    {
        $legacyId = $this->getPermissionId(DataUtilityPermissionUpgrade::LEGACY);
        if (false !== $legacyId) {
            $assignments = [
                Table::USERPERMISSIONS_USERS => 'userId',
                Table::USERPERMISSIONS_USERGROUPS => 'groupId',
            ];

            foreach (DataUtilityPermissionUpgrade::replacements() as $name) {
                $this->upsert(Table::USERPERMISSIONS, ['name' => $name], false);
                $id = $this->getPermissionId($name);

                foreach ($assignments as $table => $ownerColumn) {
                    $owners = $this->getOwners($table, $ownerColumn, $legacyId);
                    $existing = $this->getOwners($table, $ownerColumn, $id);
                    $newOwners = array_diff($owners, $existing);

                    foreach (array_chunk($newOwners, 500) as $chunk) {
                        $rows = array_map(static fn ($owner) => [$id, $owner], $chunk);
                        $this->batchInsert($table, ['permissionId', $ownerColumn], $rows);
                    }
                }
            }

            foreach (array_keys($assignments) as $table) {
                $this->delete($table, ['permissionId' => $legacyId]);
            }
        }

        $projectConfig = \Craft::$app->getProjectConfig();
        if (!$projectConfig->readOnly) {
            foreach ($projectConfig->get(ProjectConfig::PATH_USER_GROUPS) ?? [] as $uid => $group) {
                $permissions = $group['permissions'] ?? [];
                $expanded = DataUtilityPermissionUpgrade::expand($permissions);

                if ($expanded !== $permissions) {
                    $projectConfig->set(ProjectConfig::PATH_USER_GROUPS.'.'.$uid.'.permissions', $expanded);
                }
            }
        }

        \Craft::$app->getUserPermissions()->reset();

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }

    private function getPermissionId(string $name): false|int
    {
        $id = (new Query())->select('id')->from(Table::USERPERMISSIONS)->where(['name' => $name])->scalar($this->db);

        return false === $id ? false : (int) $id;
    }

    private function getOwners(string $table, string $column, int $permissionId): array
    {
        return (new Query())->select($column)->from($table)->where(['permissionId' => $permissionId])->column($this->db);
    }
}
