<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Backup;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Backup\Export\ExportStreamRunner;
use Solspace\Freeform\Bundles\Backup\Import\ImportStreamRunner;
use Solspace\Freeform\Http\Controllers\Backup\ExportController;
use Solspace\Freeform\Http\Controllers\Backup\ImportController;

#[CoversClass(ExportController::class)]
#[CoversClass(ImportController::class)]
class BackupControllersTest extends TestCase
{
    public function testControllerAndStreamUseTheSameCacheKeys(): void
    {
        $this->assertSame(ExportStreamRunner::exportKey('abc'), ExportController::exportKey('abc'));
        $this->assertSame(ExportStreamRunner::exportFileKey('abc'), ExportController::exportFileKey('abc'));
        $this->assertSame(ImportStreamRunner::importKey('abc'), ImportController::importKey('abc'));
    }

    public function testErrorPayloadMatchesTheYiiApiExceptionShape(): void
    {
        $this->assertSame(
            ['errors' => ['exporter' => ['class' => ['Exporter is required']]]],
            ImportController::errorPayload(400, 'exporter', 'class', ['Exporter is required']),
        );
    }
}
