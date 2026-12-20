<?php

namespace Solspace\Freeform\Tests\Controllers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Cp\NotificationTemplateAssetUsage;
use Solspace\Freeform\Records\NotificationTemplateRecord;

#[CoversClass(NotificationTemplateAssetUsage::class)]
final class NotificationTemplateAssetUsageTest extends TestCase
{
    public function testCountsEachAssignedAssetOncePerTemplate(): void
    {
        $database = new NotificationTemplateRecord();
        $database->wrapperId = 1;
        $database->pdfTemplateIds = '[3, 4, 4]';

        $file = new NotificationTemplateRecord();
        $file->wrapperId = 1;
        $file->pdfTemplateIds = ['4', '5'];

        $formSpecific = new NotificationTemplateRecord();
        $formSpecific->formId = 10;
        $formSpecific->wrapperId = 2;

        self::assertSame([
            'wrappers' => [1 => 2, 2 => 1],
            'pdfs' => [3 => 1, 4 => 2, 5 => 1],
        ], NotificationTemplateAssetUsage::countAssignments([$database, $file, $formSpecific]));
    }
}
