<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\ElementOptionTypesController;
use Solspace\Freeform\Http\Controllers\Api\PredefinedOptionTypesController;

#[CoversClass(ElementOptionTypesController::class)]
#[CoversClass(PredefinedOptionTypesController::class)]
class OptionTypesControllerTest extends TestCase
{
    public function testFilterAllowedKeepsOnlyPermittedTypes(): void
    {
        $a = new \ArrayObject();
        $b = new \stdClass();

        $result = ElementOptionTypesController::filterAllowed(
            [$a, $b],
            static fn (string $class) => \stdClass::class === $class,
        );

        $this->assertSame([$b], $result);
    }

    public function testFilterAllowedReindexesAndHandlesEmpty(): void
    {
        $this->assertSame([], PredefinedOptionTypesController::filterAllowed([], static fn () => true));

        $a = new \stdClass();
        $b = new \ArrayObject();
        $this->assertSame(
            [$b],
            PredefinedOptionTypesController::filterAllowed([$a, $b], static fn (string $c) => \ArrayObject::class === $c),
        );
    }
}
