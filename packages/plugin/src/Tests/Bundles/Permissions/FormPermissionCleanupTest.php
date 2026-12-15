<?php

namespace Solspace\Freeform\Tests\Bundles\Permissions;

use craft\db\Table;
use craft\services\ProjectConfig;
use craft\services\UserPermissions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Permissions\FormPermissionCleanup;
use Solspace\Freeform\Records\FormRecord;
use yii\db\Connection;
use yii\db\Query;

#[CoversClass(FormPermissionCleanup::class)]
#[CoversClass(FormRecord::class)]
final class FormPermissionCleanupTest extends TestCase
{
    private Connection $db;
    private mixed $previousCraftApp;
    private mixed $previousYiiApp;
    private ProjectConfig $projectConfig;
    private UserPermissions $userPermissions;

    protected function setUp(): void
    {
        $this->previousCraftApp = \Craft::$app;
        $this->previousYiiApp = \Yii::$app;
        $this->db = new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null]);
        $this->db->createCommand('PRAGMA foreign_keys = ON')->execute();
        $this->db->createCommand()->createTable(FormRecord::TABLE, [
            'id' => 'pk',
            'name' => 'string',
        ])->execute();
        $this->db->createCommand()->createTable(Table::USERPERMISSIONS, [
            'id' => 'pk',
            'name' => 'string NOT NULL UNIQUE',
        ])->execute();
        foreach ([Table::USERPERMISSIONS_USERS, Table::USERPERMISSIONS_USERGROUPS] as $table) {
            $this->db->createCommand()->createTable($table, [
                'permissionId' => 'integer NOT NULL REFERENCES {{%userpermissions}} ([[id]]) ON DELETE CASCADE',
            ])->execute();
        }

        $this->projectConfig = $this->createMock(ProjectConfig::class);
        $this->userPermissions = $this->createMock(UserPermissions::class);
        \Craft::$app = \Yii::$app = new class($this->db, $this->projectConfig, $this->userPermissions) {
            public function __construct(
                private Connection $db,
                private ProjectConfig $projectConfig,
                private UserPermissions $userPermissions,
            ) {}

            public function getDb(): Connection
            {
                return $this->db;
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
    }

    protected function tearDown(): void
    {
        $this->db->close();
        \Craft::$app = $this->previousCraftApp;
        \Yii::$app = $this->previousYiiApp;
    }

    public function testNewFormStartsWithCleanGrantsAndAnUpdatePreservesItsGrants(): void
    {
        $permission = 'freeform-formsmanage:1';
        $otherForm = 'freeform-formsmanage:10';
        $this->addPermission(1, $permission);
        $this->addPermission(2, $otherForm);
        $this->projectConfig->expects(self::once())->method('get')->with('users.groups')->willReturn([
            'editors' => ['permissions' => ['freeform-formsAccess', 'freeform-formsManage:1', $otherForm]],
        ]);
        $this->projectConfig->expects(self::once())->method('set')
            ->with('users.groups.editors.permissions', ['freeform-formsAccess', $otherForm])
            ->willReturn(true)
        ;
        $this->userPermissions->expects(self::once())->method('reset');

        $form = new FormRecord(['name' => 'New form']);
        self::assertTrue($form->save(false));
        self::assertSame(1, $form->id);
        $this->assertPermissions([$otherForm], [2]);

        $this->addPermission(3, $permission);
        $form->name = 'Renamed form';
        self::assertTrue($form->save(false));
        $this->assertPermissions([$otherForm, $permission], [2, 3]);
    }

    public function testRevokeClearsAllPerFormGrantsWithReadOnlyConfig(): void
    {
        $this->projectConfig->readOnly = true;
        $this->projectConfig->expects(self::never())->method('set');
        $this->userPermissions->expects(self::once())->method('reset');
        $this->addPermission(1, 'freeform-formsmanage:1');
        $this->addPermission(2, 'freeform-submissionsread:1');
        $this->addPermission(3, 'freeform-submissionsmanage:1');
        $this->addPermission(4, 'freeform-formsmanage');
        $this->addPermission(5, 'freeform-submissionsmanage:10');

        FormPermissionCleanup::revoke(1);
        FormPermissionCleanup::revoke(1);

        $this->assertPermissions(['freeform-formsmanage', 'freeform-submissionsmanage:10'], [4, 5]);
    }

    private function addPermission(int $id, string $name): void
    {
        $this->db->createCommand()->insert(Table::USERPERMISSIONS, ['id' => $id, 'name' => $name])->execute();
        foreach ([Table::USERPERMISSIONS_USERS, Table::USERPERMISSIONS_USERGROUPS] as $table) {
            $this->db->createCommand()->insert($table, ['permissionId' => $id])->execute();
        }
    }

    private function assertPermissions(array $names, array $ids): void
    {
        self::assertSame($names, (new Query())->select('name')->from(Table::USERPERMISSIONS)->orderBy('id')->column($this->db));
        foreach ([Table::USERPERMISSIONS_USERS, Table::USERPERMISSIONS_USERGROUPS] as $table) {
            $assignedIds = (new Query())->select('permissionId')->from($table)->orderBy('permissionId')->column($this->db);
            self::assertSame($ids, array_map('intval', $assignedIds));
        }
    }
}
