<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Backup;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Backup\ExportController;
use Solspace\Freeform\Http\Controllers\Backup\ImportController;

#[CoversClass(ExportController::class)]
#[CoversClass(ImportController::class)]
class BackupControllersTest extends TestCase
{
    public function testTokenCacheKeysMatchTheYiiSseStreams(): void
    {
        // The SSE actions that stay on Yii read exactly these keys.
        $this->assertSame('freeform-export-abc', ExportController::exportKey('abc'));
        $this->assertSame('freeform-export-file-abc', ExportController::exportFileKey('abc'));
        $this->assertSame('freeform-import-abc', ImportController::importKey('abc'));
    }

    public function testErrorPayloadMatchesTheYiiApiExceptionShape(): void
    {
        $this->assertSame(
            ['errors' => ['exporter' => ['class' => ['Exporter is required']]]],
            ImportController::errorPayload(400, 'exporter', 'class', ['Exporter is required']),
        );
    }
}
