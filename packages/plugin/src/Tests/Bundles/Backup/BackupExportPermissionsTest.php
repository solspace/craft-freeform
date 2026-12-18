<?php

namespace Solspace\Freeform\Tests\Bundles\Backup;

use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Backup\BackupExportPermissions;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use yii\web\ForbiddenHttpException;

#[CoversClass(BackupExportPermissions::class)]
class BackupExportPermissionsTest extends TestCase
{
    private mixed $originalApp;

    protected function setUp(): void
    {
        $this->originalApp = \Craft::$app;
        $request = $this->createConfiguredMock(Request::class, ['getIsConsoleRequest' => false]);
        \Craft::$app = new class($request) {
            public function __construct(public Request $request) {}

            public function getUser(): object
            {
                return new class {
                    public function getIsAdmin(): bool
                    {
                        return false;
                    }
                };
            }
        };
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->originalApp;
    }

    public function testExportUtilityAccessDoesNotGrantAccessToIntegrationCredentials(): void
    {
        $this->expectException(ForbiddenHttpException::class);

        PermissionHelper::asAuthenticatedUser(
            static fn () => BackupExportPermissions::requireExportAccess(['integrations' => ['selected']]),
            [strtolower(Freeform::PERMISSION_EXPORT_DATA_UTILITY_ACCESS)],
        );
    }

    public function testIntegrationManagerCanExportIntegrationCredentials(): void
    {
        PermissionHelper::asAuthenticatedUser(static function (): void {
            self::assertTrue(BackupExportPermissions::canExport('integrations'));
            BackupExportPermissions::requireExportAccess(['integrations' => ['selected']]);
        }, array_map('strtolower', [
            Freeform::PERMISSION_EXPORT_DATA_UTILITY_ACCESS,
            Freeform::PERMISSION_INTEGRATIONS_MANAGE,
        ]));
    }

    public function testNestedTemplateSelectionRequiresTemplateAccess(): void
    {
        $this->expectException(ForbiddenHttpException::class);

        PermissionHelper::asAuthenticatedUser(
            static fn () => BackupExportPermissions::requireExportAccess([
                'notification' => [],
                'templates' => ['notification' => ['selected']],
            ]),
            [strtolower(Freeform::PERMISSION_EXPORT_DATA_UTILITY_ACCESS)],
        );
    }
}
