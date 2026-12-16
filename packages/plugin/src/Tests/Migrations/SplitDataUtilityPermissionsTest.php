<?php

namespace Solspace\Freeform\Tests\Migrations;

use craft\db\Query;
use craft\db\Table;
use craft\services\ProjectConfig;
use craft\services\UserPermissions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Permissions\DataUtilityPermissionUpgrade;
use Solspace\Freeform\migrations\m261215_180000_SplitDataUtilityPermissions;
use yii\db\Connection;

#[CoversClass(m261215_180000_SplitDataUtilityPermissions::class)]
#[CoversClass(DataUtilityPermissionUpgrade::class)]
class SplitDataUtilityPermissionsTest extends TestCase
{
    #[TestWith([false])]
    #[TestWith([true])]
    public function testMigratesOnlyDirectLegacyGrants(bool $readOnly): void
    {
        $previousApp = \Craft::$app;
        $previousYii = \Yii::$app;
        $db = new Connection(['dsn' => 'sqlite::memory:']);
        $projectConfig = $this->createMock(ProjectConfig::class);
        $projectConfig->readOnly = $readOnly;
        $userPermissions = $this->createMock(UserPermissions::class);
        $userPermissions->expects(self::exactly(2))->method('reset');

        $legacy = DataUtilityPermissionUpgrade::LEGACY;
        [$import, $export, $merge] = DataUtilityPermissionUpgrade::replacements();
        $projectConfig->method('get')->with(ProjectConfig::PATH_USER_GROUPS)->willReturn([
            'legacy' => ['permissions' => ['accesscp', $legacy, $export]],
            'other' => ['permissions' => ['accesscp', $export]],
        ]);
        $projectConfig->expects($readOnly ? self::never() : self::exactly(2))
            ->method('set')->with('users.groups.legacy.permissions', ['accesscp', $export, $import, $merge])
        ;

        \Craft::$app = \Yii::$app = new class($projectConfig, $userPermissions) {
            public function __construct(private ProjectConfig $projectConfig, private UserPermissions $userPermissions) {}

            public function get(string $id, bool $throwException = true): mixed
            {
                return null;
            }

            public function getProjectConfig(): ProjectConfig
            {
                return $this->projectConfig;
            }

            public function getUserPermissions(): UserPermissions
            {
                return $this->userPermissions;
            }
        };

        ob_start();

        try {
            $db->createCommand('CREATE TABLE userpermissions (id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE)')->execute();
            $db->createCommand()->batchInsert(Table::USERPERMISSIONS, ['id', 'name'], [[1, $legacy], [2, $export], [3, 'accesscp']])->execute();

            $tables = [Table::USERPERMISSIONS_USERS => 'userId', Table::USERPERMISSIONS_USERGROUPS => 'groupId'];
            foreach ($tables as $table => $ownerColumn) {
                $db->createCommand()->createTable($table, [
                    'permissionId' => 'INTEGER NOT NULL',
                    $ownerColumn => 'INTEGER NOT NULL',
                    'PRIMARY KEY ([[permissionId]], [['.$ownerColumn.']])',
                ])->execute();
                $db->createCommand()->batchInsert($table, ['permissionId', $ownerColumn], [[1, 1], [2, 1], [3, 1], [2, 2]])->execute();
            }

            $migration = new m261215_180000_SplitDataUtilityPermissions(['db' => $db]);
            self::assertTrue($migration->safeUp());
            self::assertTrue($migration->safeUp());

            foreach ($tables as $table => $ownerColumn) {
                $query = (new Query())
                    ->select('p.name')
                    ->from(['a' => $table])
                    ->innerJoin(['p' => Table::USERPERMISSIONS], '[[p.id]] = [[a.permissionId]]')
                ;
                self::assertEqualsCanonicalizing(['accesscp', $import, $export, $merge], (clone $query)->where([$ownerColumn => 1])->column($db));
                self::assertSame([$export], (clone $query)->where([$ownerColumn => 2])->column($db));
            }
        } finally {
            ob_end_clean();
            $db->close();
            \Craft::$app = $previousApp;
            \Yii::$app = $previousYii;
        }
    }
}
