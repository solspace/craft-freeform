<?php

namespace Solspace\Freeform\Tests\Library\Activity;

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Migrations\SoftMigrationDb;
use Solspace\Freeform\migrations\m261028_120000_AddActivityLog;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversNothing]
class ActivityUpgradeTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([null, 'minimal'])]
    #[TestWith(['custom', 'custom'])]
    #[TestWith(['standard', 'standard'])]
    #[TestWith(['detailed', 'detailed'])]
    public function testUpgradeDefaultsToMinimalWithoutReplacingAnExplicitChoice(?string $configured, string $expected): void
    {
        $config = new class($configured) extends ProjectConfig {
            public bool $readOnly = false;

            public function __construct(public ?string $mode) {}

            public function get(?string $path = null, bool $getFromExternalConfig = false): mixed
            {
                return 'plugins.freeform.settings.activityMode' === $path ? $this->mode : null;
            }

            public function set(string $path, mixed $value, ?string $message = null, bool $updateTimestamp = true, bool $force = false): bool
            {
                $this->mode = $value;

                return true;
            }
        };
        app()->instance(ProjectConfig::class, $config);

        $db = $this->createMock(SoftMigrationDb::class);
        $db->method('tableExists')->willReturn(true);
        $migration = (new \ReflectionClass(m261028_120000_AddActivityLog::class))->newInstanceWithoutConstructor();
        $migration->db = $db;
        self::assertTrue($migration->safeUp());
        self::assertSame($expected, $config->mode);
    }
}
