<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Queue;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Queue\QueuePingController;

#[CoversClass(QueuePingController::class)]
class QueuePingControllerTest extends TestCase
{
    public function testIsValidPingToken(): void
    {
        $this->assertTrue(QueuePingController::isValidPingToken('abc', 'abc'));
        $this->assertFalse(QueuePingController::isValidPingToken('abd', 'abc'));
        $this->assertFalse(QueuePingController::isValidPingToken(null, 'abc'));
        $this->assertFalse(QueuePingController::isValidPingToken('', ''));
        $this->assertFalse(QueuePingController::isValidPingToken('abc', null));
        $this->assertFalse(QueuePingController::isValidPingToken(['abc'], 'abc'));
    }

    public function testResolveIntervalHasFiveSecondFloor(): void
    {
        $this->assertSame(5, QueuePingController::resolveInterval(0));
        $this->assertSame(5, QueuePingController::resolveInterval(-10));
        $this->assertSame(600, QueuePingController::resolveInterval(600));
    }
}
