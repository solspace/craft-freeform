<?php

namespace Solspace\Freeform\Tests\Library\DataObjects;

use craft\web\View;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;

#[CoversClass(NotificationTemplate::class)]
class NotificationTemplateTest extends TestCase
{
    public function testSourceReadingLeavesPdfTwigForInspectionAndDeliveryStillResolvesIds(): void
    {
        $app = \Craft::$app;
        $path = tempnam(sys_get_temp_dir(), 'freeform-notification-');
        $expression = '{{ 1 + 1 }}, 3';

        try {
            file_put_contents($path, "{# templateName: Test notification #}\n{# pdfTemplates: {$expression} #}\n<p>Hello</p>\n");
            $view = $this->createMock(View::class);
            $view->expects(self::once())
                ->method('renderString')
                ->with($expression, [], View::TEMPLATE_MODE_CP)
                ->willReturn('2, 3')
            ;
            \Craft::$app = (object) ['view' => $view];

            $source = NotificationTemplate::fromFileSource($path, false);
            self::assertSame($expression, $source->getPdfTemplateIdsSource());
            self::assertSame([], $source->getPdfTemplateIds());
            self::assertSame('<p>Hello</p>', trim($source->getBody()));

            $notification = NotificationTemplate::fromFile($path, false);
            self::assertSame(['2', '3'], $notification->getPdfTemplateIds());
        } finally {
            \Craft::$app = $app;
            unlink($path);
        }
    }
}
