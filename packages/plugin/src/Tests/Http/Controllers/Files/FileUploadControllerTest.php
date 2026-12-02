<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Files;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Files\FileUploadController;

#[CoversClass(FileUploadController::class)]
class FileUploadControllerTest extends TestCase
{
    public function testHasReachedFileLimit(): void
    {
        $this->assertFalse(FileUploadController::hasReachedFileLimit(0, 1));
        $this->assertTrue(FileUploadController::hasReachedFileLimit(1, 1));
        $this->assertTrue(FileUploadController::hasReachedFileLimit(3, 2));
    }

    public function testWithoutAssetIdReindexes(): void
    {
        $this->assertSame([1, 3], FileUploadController::withoutAssetId([1, 2, 3], 2));
        $this->assertSame(['4'], FileUploadController::withoutAssetId(['4', '5'], 5));
        $this->assertSame([], FileUploadController::withoutAssetId([9], 9));
    }

    public function testErrorPayload(): void
    {
        $this->assertSame(
            ['type' => 'field-error', 'messages' => ['a', 'b']],
            FileUploadController::errorPayload([3 => 'a', 7 => 'b'])
        );
    }
}
