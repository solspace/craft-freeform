<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Concerns;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\LimitedUsersSaveController;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;

#[CoversClass(ReadsRequestBody::class)]
class ReadsRequestBodyTest extends TestCase
{
    public function testJsonBodyIsDecodedUntouched(): void
    {
        $this->assertSame(
            ['name' => '  padded  ', 'description' => '', 'items' => [['a' => null]]],
            LimitedUsersSaveController::parseBody('{"name":"  padded  ","description":"","items":[{"a":null}]}', 'application/json; charset=UTF-8'),
        );
    }

    public function testNonObjectJsonYieldsEmptyBody(): void
    {
        $this->assertSame([], LimitedUsersSaveController::parseBody('"text"', 'application/json'));
        $this->assertSame([], LimitedUsersSaveController::parseBody('{broken', 'application/json'));
    }

    public function testFormEncodedBody(): void
    {
        $this->assertSame(
            ['id' => '5', 'values' => ['name' => 'N', 'metadata' => ['k' => 'v ']]],
            LimitedUsersSaveController::parseBody('id=5&values%5Bname%5D=N&values%5Bmetadata%5D%5Bk%5D=v+', 'application/x-www-form-urlencoded'),
        );
        $this->assertSame(['a' => '1'], LimitedUsersSaveController::parseBody('a=1', null));
    }

    public function testEmptyBody(): void
    {
        $this->assertSame([], LimitedUsersSaveController::parseBody('', 'application/json'));
        $this->assertSame([], LimitedUsersSaveController::parseBody('  ', null));
    }
}
