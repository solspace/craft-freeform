<?php

namespace Solspace\Freeform\Tests\Services\Pro;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Export\Implementations\Csv\ExportCsv;
use Solspace\Freeform\Events\Export\Profiles\RegisterExporterEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(RegisterExporterEvent::class)]
class RegisterExporterNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        $this->assertFalse(is_subclass_of(RegisterExporterEvent::class, Event::class));
    }

    public function testBuiltInExportersRegisterOnEvent(): void
    {
        $event = new RegisterExporterEvent();
        $event
            ->addExporter('excel', ExportCsv::class)
            ->addExporter('csv', ExportCsv::class)
        ;

        $this->assertSame(ExportCsv::class, $event->getExporters()['csv']);
    }

    public function testExternalListenerCanAddExporter(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(
            RegisterExporterEvent::class,
            static function (RegisterExporterEvent $event): void {
                $event->addExporter('csv', ExportCsv::class);
            }
        );

        $event = $dispatcher->dispatch(new RegisterExporterEvent());

        $this->assertArrayHasKey('csv', $event->getExporters());
    }
}
