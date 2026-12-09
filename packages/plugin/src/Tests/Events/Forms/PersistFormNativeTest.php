<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\AfterSavePersistFormEvent;
use Solspace\Freeform\Events\Forms\CreatePersistFormEvent;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpdatePersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(PersistFormEvent::class)]
#[CoversClass(CreatePersistFormEvent::class)]
#[CoversClass(UpdatePersistFormEvent::class)]
#[CoversClass(UpsertPersistFormEvent::class)]
#[CoversClass(AfterSavePersistFormEvent::class)]
class PersistFormNativeTest extends TestCase
{
    private const PHASES = [
        CreatePersistFormEvent::class,
        UpdatePersistFormEvent::class,
        UpsertPersistFormEvent::class,
        AfterSavePersistFormEvent::class,
    ];

    public function testEventsAreNotYiiBased(): void
    {
        self::assertFalse(is_subclass_of(PersistFormEvent::class, Event::class));

        foreach (self::PHASES as $class) {
            self::assertTrue(is_subclass_of($class, PersistFormEvent::class), $class);
            self::assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testEachPhaseDispatchesOnlyToItsOwnListeners(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = [];

        foreach (self::PHASES as $class) {
            $dispatcher->listen($class, static function (PersistFormEvent $event) use (&$seen, $class): void {
                $seen[] = $class;
                self::assertInstanceOf($class, $event);
            });
        }

        $payload = (object) ['form' => (object) []];
        $dispatcher->dispatch(new UpdatePersistFormEvent($payload, 5));
        $dispatcher->dispatch(new UpsertPersistFormEvent($payload, 5));

        self::assertSame([UpdatePersistFormEvent::class, UpsertPersistFormEvent::class], $seen);
    }

    public function testToPhasePreservesFormErrorsAndRecords(): void
    {
        $form = $this->createMock(Form::class);
        $field = $this->getMockBuilder(FormFieldRecord::class)->disableOriginalConstructor()->onlyMethods(['__get'])->getMock();
        $field->method('__get')->with('uid')->willReturn('field-uid');
        $payload = (object) ['form' => (object) ['uid' => 'abc']];

        $source = new UpdatePersistFormEvent($payload, 7);
        $source->setForm($form)
            ->addFieldRecord($field)
            ->addToResponse('custom', 'value')
            ->addErrorsToResponse('form', ['handle' => ['Taken']])
        ;

        foreach ([UpsertPersistFormEvent::class, AfterSavePersistFormEvent::class, CreatePersistFormEvent::class] as $class) {
            $next = $source->toPhase($class);

            self::assertInstanceOf($class, $next);
            self::assertNotSame($source, $next);
            self::assertSame($payload, $next->getPayload());
            self::assertSame(7, $next->getFormId());
            self::assertSame($form, $next->getForm());
            self::assertSame($field, $next->getFieldRecord('field-uid'));
            self::assertSame($source->getResponseData(), $next->getResponseData());
            self::assertSame(400, $next->getStatus());
            self::assertTrue($next->hasErrors());
            self::assertSame(['handle' => ['Taken']], $next->getErrorsFor('form'));
        }
    }

    public function testPhaseStateIsSharedAcrossListenersAndCarriedToTheNextPhase(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $form = $this->createMock(Form::class);

        $dispatcher->listen(UpdatePersistFormEvent::class, static fn (PersistFormEvent $event) => $event->setForm($form));
        $dispatcher->listen(UpdatePersistFormEvent::class, static fn (PersistFormEvent $event) => $event->addToResponse('first', true));
        $dispatcher->listen(UpsertPersistFormEvent::class, static fn (PersistFormEvent $event) => $event->addToResponse('second', true));

        $seenForm = null;
        $seenData = null;
        $dispatcher->listen(AfterSavePersistFormEvent::class, static function (PersistFormEvent $event) use (&$seenForm, &$seenData): void {
            $seenForm = $event->getForm();
            $seenData = $event->getResponseData();
        });

        $event = new UpdatePersistFormEvent((object) [], 3);
        $dispatcher->dispatch($event);
        $event = $event->toPhase(UpsertPersistFormEvent::class);
        $dispatcher->dispatch($event);
        $event = $event->toPhase(AfterSavePersistFormEvent::class);
        $dispatcher->dispatch($event);

        self::assertSame($form, $seenForm);
        self::assertSame(['first' => true, 'second' => true], $seenData);
    }

    public function testToPhaseCopiesDoNotLeakBackIntoTheSource(): void
    {
        $source = new UpdatePersistFormEvent((object) [], 1);
        $next = $source->toPhase(UpsertPersistFormEvent::class);
        $next->addErrorsToResponse('form', ['name' => ['Required']]);

        self::assertFalse($source->hasErrors());
        self::assertNull($source->getStatus());
        self::assertTrue($next->hasErrors());
    }

    public function testToPhaseRejectsUnrelatedClasses(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new UpdatePersistFormEvent((object) [], 1))->toPhase(\stdClass::class);
    }
}
