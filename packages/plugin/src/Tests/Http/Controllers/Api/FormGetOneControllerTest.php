<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\FormGetOneController;

#[CoversClass(FormGetOneController::class)]
class FormGetOneControllerTest extends TestCase
{
    public function testIsAccessGranted(): void
    {
        $this->assertTrue(FormGetOneController::isAccessGranted(true, false));
        $this->assertTrue(FormGetOneController::isAccessGranted(false, true));
        $this->assertTrue(FormGetOneController::isAccessGranted(true, true));
        $this->assertFalse(FormGetOneController::isAccessGranted(false, false));
    }
}
