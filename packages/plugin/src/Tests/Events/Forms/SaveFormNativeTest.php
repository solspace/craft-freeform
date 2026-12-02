<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Fields\Implementations\FileUpload\FileUploadBundle;
use Solspace\Freeform\Bundles\Form\Context\Session\SessionContext;
use Solspace\Freeform\Bundles\Form\SaveForm\Events\SavedFormsPurgedEvent;
use Solspace\Freeform\Bundles\Form\SaveForm\Events\SaveFormEvent;
use Solspace\Freeform\Bundles\Form\SpamControl\FormInitTime;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(SaveFormEvent::class)]
#[CoversClass(SavedFormsPurgedEvent::class)]
#[CoversClass(FormInitTime::class)]
#[CoversClass(SessionContext::class)]
#[CoversClass(FileUploadBundle::class)]
class SaveFormNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        self::assertFalse(is_subclass_of(SaveFormEvent::class, Event::class));
        self::assertFalse(is_subclass_of(SavedFormsPurgedEvent::class, Event::class));
        self::assertContains(FormEventInterface::class, class_implements(SaveFormEvent::class));
    }

    public function testSaveFormEventExposesTheFormAndReachesEveryListener(): void
    {
        $form = $this->createMock(Form::class);
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = [];
        $dispatcher->listen(SaveFormEvent::class, static function (SaveFormEvent $event) use (&$seen): void {
            $seen[] = ['first', $event->getForm()];
        });
        $dispatcher->listen(SaveFormEvent::class, static function (SaveFormEvent $event) use (&$seen): void {
            $seen[] = ['second', $event->getForm()];
        });

        $event = $dispatcher->dispatch(new SaveFormEvent($form));

        self::assertSame([['first', $form], ['second', $form]], $seen);
        self::assertSame($form, $event->getForm());
        self::assertSame(['form'], $event->fields());
    }

    public function testFormInitTimeRegistersNativelyAndClearsTheInitTime(): void
    {
        $arrayDispatcher = new ArrayEventDispatcher();
        $dispatcher = new FreeformDispatcher($arrayDispatcher);
        new FormInitTime($dispatcher);

        self::assertTrue($dispatcher->hasListeners(SaveFormEvent::class));

        $form = $this->formWithProperties([FormInitTime::KEY => 123, 'other' => 'kept']);
        $dispatcher->dispatch(new SaveFormEvent($form));

        self::assertNull($form->getProperties()->get(FormInitTime::KEY));
        self::assertSame('kept', $form->getProperties()->get('other'));
    }

    public function testSessionContextClearsTheFormHash(): void
    {
        $context = (new \ReflectionClass(SessionContext::class))->newInstanceWithoutConstructor();
        $form = $this->formWithProperties([Form::HASH_KEY => 'hash', 'other' => 'kept']);

        $context->cleanupOnSaveForm(new SaveFormEvent($form));

        self::assertNull($form->getProperties()->get(Form::HASH_KEY));
        self::assertSame('kept', $form->getProperties()->get('other'));
    }

    public function testFileUploadBundleListensForSaveFormEvent(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new FileUploadBundle($dispatcher);

        self::assertTrue($dispatcher->hasListeners(SaveFormEvent::class));
    }

    public function testSavedFormsPurgedEventPayloadIsPreserved(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $received = null;
        $dispatcher->listen(SavedFormsPurgedEvent::class, static function (SavedFormsPurgedEvent $event) use (&$received): void {
            $received = $event;
        });

        $records = [['id' => 1, 'token' => 'abc', 'formId' => 7]];
        $dispatched = $dispatcher->dispatch(new SavedFormsPurgedEvent($records, SavedFormsPurgedEvent::REASON_TTL_EXPIRED, '2026-10-01 12:00:00', 28));

        self::assertSame($dispatched, $received);
        self::assertSame($records, $received->records);
        self::assertSame(
            [
                'records' => $records,
                'reason' => 'ttl_expired',
                'cutoff' => '2026-10-01 12:00:00',
                'ttlDays' => 28,
            ],
            $received->toArray(),
        );
        self::assertSame(['records', 'reason', 'cutoff', 'ttlDays'], $received->fields());
    }

    public function testDispatcherReportsWhetherAnEventHasListeners(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());

        self::assertFalse($dispatcher->hasListeners(SavedFormsPurgedEvent::class));

        $dispatcher->listen(SavedFormsPurgedEvent::class, static fn () => null);

        self::assertTrue($dispatcher->hasListeners(SavedFormsPurgedEvent::class));
        self::assertFalse($dispatcher->hasListeners(SaveFormEvent::class));
    }

    private function formWithProperties(array $properties): Form
    {
        $form = $this->createMock(Form::class);
        $bag = new PropertyBag($form);
        foreach ($properties as $key => $value) {
            $bag->set($key, $value);
        }
        $form->method('getProperties')->willReturn($bag);

        return $form;
    }
}
