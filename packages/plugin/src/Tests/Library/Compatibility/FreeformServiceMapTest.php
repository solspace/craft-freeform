<?php

namespace Solspace\Freeform\Tests\Library\Compatibility;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Compatibility\FreeformServiceMap;
use Solspace\Freeform\Services\DiagnosticsService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Services\SubmissionsService;

#[CoversClass(FreeformServiceMap::class)]
class FreeformServiceMapTest extends TestCase
{
    public function testComponentsAreUniqueIdsAndClasses(): void
    {
        $map = FreeformServiceMap::components();

        $this->assertNotEmpty($map);
        $this->assertSame(\count($map), \count(array_unique(array_keys($map))));
        $this->assertSame(\count($map), \count(array_unique(array_values($map))));

        foreach ($map as $id => $class) {
            $this->assertIsString($id);
            $this->assertNotSame('', $id);
            $this->assertTrue(class_exists($class), "Missing service class {$class}");
        }
    }

    public function testPhase1SliceServicesAreMapped(): void
    {
        $this->assertSame(FormsService::class, FreeformServiceMap::classFor('forms'));
        $this->assertSame(SettingsService::class, FreeformServiceMap::classFor('settings'));
        $this->assertSame(DiagnosticsService::class, FreeformServiceMap::classFor('diagnostics'));
        $this->assertSame(SubmissionsService::class, FreeformServiceMap::classFor('submissions'));

        $this->assertSame('forms', FreeformServiceMap::idFor(FormsService::class));
        $this->assertNull(FreeformServiceMap::classFor('not-a-service'));
        $this->assertNull(FreeformServiceMap::idFor(\stdClass::class));
    }
}
