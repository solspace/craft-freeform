<?php

namespace Solspace\Freeform\Tests\Events\Export;

use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Export\AbstractSubmissionExport;
use Solspace\Freeform\Bundles\Export\Collections\FieldDescriptorCollection;
use Solspace\Freeform\Bundles\Export\EventListeners\ConvertValuesToString;
use Solspace\Freeform\Bundles\Export\EventListeners\DateFormatter;
use Solspace\Freeform\Bundles\Export\EventListeners\FileUrlFormatter;
use Solspace\Freeform\Bundles\Export\EventListeners\NewLineRemoval;
use Solspace\Freeform\Bundles\Export\Events\PrepareExportValueEvent;
use Solspace\Freeform\Bundles\Export\Interfaces\StringValueExportInterface;
use Solspace\Freeform\Bundles\Export\Objects\FieldDescriptor;
use Solspace\Freeform\Bundles\Export\SubmissionExportInterface;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\TextareaField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\DataObjects\ExportSettings;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use Solspace\Freeform\Tests\Helpers\UsesFreeformDispatcher;
use yii\base\Event;

#[CoversClass(PrepareExportValueEvent::class)]
#[CoversClass(AbstractSubmissionExport::class)]
#[CoversClass(ConvertValuesToString::class)]
#[CoversClass(DateFormatter::class)]
#[CoversClass(FileUrlFormatter::class)]
#[CoversClass(NewLineRemoval::class)]
class PrepareExportValueNativeTest extends TestCase
{
    use UsesFreeformDispatcher;

    public function testEventIsNotYiiBased(): void
    {
        self::assertFalse(is_subclass_of(PrepareExportValueEvent::class, Event::class));
    }

    public function testListenersMutateValueThroughTheDispatcher(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(PrepareExportValueEvent::class, static fn (PrepareExportValueEvent $event) => $event->setValue('first'));
        $dispatcher->listen(PrepareExportValueEvent::class, static fn (PrepareExportValueEvent $event) => $event->setValue($event->getValue().'-second'));

        $event = $dispatcher->dispatch($this->event(null, 'raw'));

        self::assertSame('first-second', $event->getValue());
        self::assertInstanceOf(SubmissionExportInterface::class, $event->getExporter());
        self::assertSame('x', $event->getDescriptor()->getId());
        self::assertNull($event->getField());
    }

    public function testDateFormatterRegistersNativelyAndFormatsDates(): void
    {
        new DateFormatter();

        $event = $this->dispatcher->dispatch($this->event(null, new \DateTime('2026-11-24 10:11:12')));

        self::assertSame('2026-11-24 10:11:12', $event->getValue());
    }

    public function testConvertValuesToStringOnlyActsOnStringExporters(): void
    {
        new ConvertValuesToString();

        $string = $this->dispatcher->dispatch($this->event(null, ['a', ['b', 'c']], $this->stringExporter()));
        $plain = $this->dispatcher->dispatch($this->event(null, ['a', 'b']));

        self::assertSame('a, b, c', $string->getValue());
        self::assertSame(['a', 'b'], $plain->getValue());
    }

    public function testConvertValuesToStringFormatsTrackingParameters(): void
    {
        new ConvertValuesToString();

        $exporter = $this->stringExporter();
        $event = $this->dispatcher->dispatch($this->event(null, ['utm' => 'x', 'ref' => 'y'], $exporter, 'trackingParameters'));

        self::assertSame('utm: x, ref: y', $event->getValue());
    }

    public function testNewLineRemovalHonoursExportSettings(): void
    {
        new NewLineRemoval();

        $field = $this->createMock(TextareaField::class);
        $removing = $this->dispatcher->dispatch($this->event($field, "a\n\n b\r\nc", $this->exporter(new ExportSettings(removeNewlines: true))));
        $keeping = $this->dispatcher->dispatch($this->event($field, "a\nb", $this->exporter(new ExportSettings(removeNewlines: false))));

        self::assertSame('a b c', $removing->getValue());
        self::assertSame("a\nb", $keeping->getValue());
    }

    public function testFileUrlFormatterRegistersOnTheNativeEvent(): void
    {
        $this->dispatcher->listen(PrepareExportValueEvent::class, static fn () => null);
        self::assertTrue($this->dispatcher->hasListeners(PrepareExportValueEvent::class));

        $before = $this->dispatcher;
        $fresh = new FreeformDispatcher(new ArrayEventDispatcher());
        Container::getInstance()->instance(FreeformDispatcher::class, $fresh);
        new FileUrlFormatter();

        self::assertNotSame($before, $fresh);
        self::assertTrue($fresh->hasListeners(PrepareExportValueEvent::class));

        // Non-file, non-table fields are left untouched.
        $event = $fresh->dispatch($this->event(null, 'plain'));
        self::assertSame('plain', $event->getValue());
    }

    public function testAbstractExportDispatchesAndUsesTheFilteredValue(): void
    {
        $this->dispatcher->listen(PrepareExportValueEvent::class, static function (PrepareExportValueEvent $event): void {
            $event->setValue(strtoupper((string) $event->getValue()));
        });

        $element = $this->getMockBuilder(Submission::class)->disableOriginalConstructor()->onlyMethods(['__get'])->getMock();
        $element->method('__get')->with('customHandle')->willReturn('hello');

        $query = $this->createMock(SubmissionQuery::class);
        $query->method('batch')->willReturn([[$element]]);

        $export = new class($this->createMock(Form::class), $query, new FieldDescriptorCollection([new FieldDescriptor('customHandle', 'Custom')])) extends AbstractSubmissionExport {
            public static function getLabel(): string
            {
                return 'Test';
            }

            public function getMimeType(): string
            {
                return 'text/plain';
            }

            public function getFileExtension(): string
            {
                return 'txt';
            }

            public function export($resource): void {}
        };

        $rows = iterator_to_array($export->getRowBatch(), false);

        self::assertCount(1, $rows);
        self::assertSame('HELLO', $rows[0][0][0]->getValue());
    }

    private function stringExporter(): SubmissionExportInterface
    {
        return new class($this->createMock(Form::class), $this->createMock(SubmissionQuery::class), new FieldDescriptorCollection(), new ExportSettings()) implements SubmissionExportInterface, StringValueExportInterface {
            public function __construct(
                Form $form,
                ElementQueryInterface $query,
                FieldDescriptorCollection $fieldDescriptors,
                ExportSettings $settings,
            ) {}

            public static function getLabel(): string
            {
                return 'String';
            }

            public function getMimeType(): string
            {
                return 'text/plain';
            }

            public function getFileExtension(): string
            {
                return 'txt';
            }

            public function getSettings(): ExportSettings
            {
                return new ExportSettings();
            }

            public function export($resource): void {}

            public function getQuery(): ElementQueryInterface
            {
                throw new \LogicException('Not used.');
            }

            public function getRowBatch(int $size = 100): \Generator
            {
                yield from [];
            }
        };
    }

    private function exporter(?ExportSettings $settings = null): SubmissionExportInterface
    {
        $exporter = $this->createMock(SubmissionExportInterface::class);
        $exporter->method('getSettings')->willReturn($settings ?? new ExportSettings());

        return $exporter;
    }

    private function event(?FieldInterface $field, mixed $value, ?SubmissionExportInterface $exporter = null, string $descriptorId = 'x'): PrepareExportValueEvent
    {
        return new PrepareExportValueEvent(
            $exporter ?? $this->exporter(),
            new FieldDescriptor($descriptorId, 'Label'),
            $this->createMock(Submission::class),
            $field,
            $value,
        );
    }
}
