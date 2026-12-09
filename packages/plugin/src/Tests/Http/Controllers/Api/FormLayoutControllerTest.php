<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\FormCreationAvailabilityController;
use Solspace\Freeform\Http\Controllers\Api\FormLayoutController;
use Solspace\Freeform\Http\Controllers\Concerns\RequiresFormAccess;

#[CoversClass(FormLayoutController::class)]
#[CoversClass(FormCreationAvailabilityController::class)]
class FormLayoutControllerTest extends TestCase
{
    public function testToPayloadKeepsOnlyPublicPropertiesOfPlainObjects(): void
    {
        $field = new class {
            public string $handle = 'email';
            public array $meta = ['a' => 1];
            private string $secret = 'hidden';

            public function secret(): string
            {
                return $this->secret;
            }
        };

        $this->assertSame(
            [['handle' => 'email', 'meta' => ['a' => 1]]],
            FormLayoutController::toPayload(new \ArrayIterator([5 => $field])),
        );
    }

    public function testToPayloadUsesJsonSerializable(): void
    {
        $field = new class implements \JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['id' => 7, 'nested' => new class {
                    public int $x = 1;
                }];
            }
        };

        $this->assertSame([['id' => 7, 'nested' => ['x' => 1]]], FormLayoutController::toPayload([$field]));
    }

    public function testToPayloadEmpty(): void
    {
        $this->assertSame([], FormLayoutController::toPayload([]));
    }

    public function testCreationAvailabilityPayload(): void
    {
        $this->assertSame(['canCreate' => true], FormCreationAvailabilityController::toPayload(false));
        $this->assertSame(['canCreate' => false], FormCreationAvailabilityController::toPayload(true));
    }

    public function testFormAccessGate(): void
    {
        $gate = new class {
            use RequiresFormAccess;
        };

        $this->assertTrue($gate::isFormAccessGranted(true, false));
        $this->assertTrue($gate::isFormAccessGranted(false, true));
        $this->assertFalse($gate::isFormAccessGranted(false, false));
    }
}
