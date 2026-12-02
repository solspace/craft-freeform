<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Concerns;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\EntriesController;
use Solspace\Freeform\Http\Controllers\Concerns\ParsesIdList;

#[CoversClass(ParsesIdList::class)]
class ParsesIdListTest extends TestCase
{
    public function testParsesCommaSeparatedIds(): void
    {
        $this->assertSame(['1', '2', '3'], EntriesController::parseIdList('1,2,3'));
        $this->assertSame(['7'], EntriesController::parseIdList('7'));
    }

    public function testEmptyOrNonStringReturnsNull(): void
    {
        $this->assertNull(EntriesController::parseIdList(null));
        $this->assertNull(EntriesController::parseIdList(''));
        $this->assertNull(EntriesController::parseIdList(['1']));
    }
}
