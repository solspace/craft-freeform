<?php

namespace Solspace\Freeform\Tests\Migrations;

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\migrations\m261028_120000_AddActivityLog;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(m261028_120000_AddActivityLog::class)]
class AddActivityLogTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([true, '5.17.7', null, null, null])]
    #[TestWith([true, null, null, null, null])]
    #[TestWith([true, '5.17.7', 'custom', null, 'custom'])]
    #[TestWith([true, '5.18.0.3', null, 'minimal', null])]
    #[TestWith([true, '5.18.0.3', null, 'detailed', null])]
    #[TestWith([false, '5.18.0.3', null, 'minimal', null])]
    #[TestWith([false, '5.18.0.3', null, 'detailed', null])]
    #[TestWith([false, '5.18.0.3', null, null, null])]
    #[TestWith([false, '5.19.0', null, 'custom', null])]
    #[TestWith([false, '5.17.7', null, null, 'minimal'])]
    #[TestWith([false, null, null, null, 'minimal'])]
    #[TestWith([false, '5.17.7', 'standard', null, 'standard'])]
    #[TestWith([false, '5.17.7', 'custom', null, 'custom'])]
    public function testUpgradeCreatesTheTableWithoutOverwritingReadOnlyOrDeployedConfig(
        bool $readOnly,
        ?string $incomingSchemaVersion,
        ?string $storedMode,
        ?string $incomingMode,
        ?string $expectedMode,
    ): void {
        $working = ['plugins' => ['freeform' => ['settings' => ['activityMode' => $storedMode]]]];
        $incoming = ['plugins' => ['freeform' => ['schemaVersion' => $incomingSchemaVersion, 'settings' => ['activityMode' => $incomingMode]]]];
        $config = $this->getMockBuilder(ProjectConfig::class)->disableOriginalConstructor()->onlyMethods(['get', 'set'])->getMock();
        $config->readOnly = $readOnly;
        $config->method('get')->willReturnCallback(static function (?string $path = null, bool $external = false) use (&$working, &$incoming) {
            $value = $external ? $incoming : $working;
            foreach (explode('.', (string) $path) as $segment) {
                $value = $value[$segment] ?? null;
            }

            return $value;
        });
        $config->method('set')->willReturnCallback(static function ($path, $value) use (&$working, $config): bool {
            if ($config->readOnly) {
                throw new \LogicException('Read-only project config must not be changed.');
            }
            $working['plugins']['freeform']['settings']['activityMode'] = $value;

            return true;
        });
        $originalWorking = $working;
        app()->instance(ProjectConfig::class, $config);
        ob_start();

        try {
            $migration = new m261028_120000_AddActivityLog();
            self::assertTrue($migration->safeUp());
            self::assertTrue($migration->safeUp());
            self::assertTrue(Schema::hasTable('freeform_activity'));
            if (null === $expectedMode) {
                self::assertSame($originalWorking, $working);
            } else {
                self::assertSame($expectedMode, $working['plugins']['freeform']['settings']['activityMode']);
            }
        } finally {
            Schema::dropIfExists('freeform_activity');
            ob_end_clean();
        }
    }
}
