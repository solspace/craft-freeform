<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\ContextRetrievalEvent;
use Solspace\Freeform\Events\Forms\GraphQLRequestEvent;
use Solspace\Freeform\Events\Forms\HeadlessRequestEvent;
use Solspace\Freeform\Events\Forms\PrepareAjaxResponsePayloadEvent;
use Solspace\Freeform\Events\Forms\ReturnUrlEvent;
use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Events\Forms\SubmitResponseEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(PrepareAjaxResponsePayloadEvent::class)]
#[CoversClass(ReturnUrlEvent::class)]
#[CoversClass(SendNotificationsEvent::class)]
#[CoversClass(GraphQLRequestEvent::class)]
#[CoversClass(HeadlessRequestEvent::class)]
#[CoversClass(SubmitResponseEvent::class)]
#[CoversClass(ContextRetrievalEvent::class)]
class FormResponseNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            PrepareAjaxResponsePayloadEvent::class,
            ReturnUrlEvent::class,
            SendNotificationsEvent::class,
            GraphQLRequestEvent::class,
            HeadlessRequestEvent::class,
            SubmitResponseEvent::class,
            ContextRetrievalEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testAjaxAndReturnUrlDispatchIndependently(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = [];

        $dispatcher->listen(PrepareAjaxResponsePayloadEvent::class, static function (PrepareAjaxResponsePayloadEvent $event) use (&$seen): void {
            $event->add('token', 'abc');
            $seen[] = 'ajax';
        });
        $dispatcher->listen(ReturnUrlEvent::class, static function (ReturnUrlEvent $event) use (&$seen): void {
            $event->setReturnUrl('/thanks');
            $seen[] = 'return';
        });
        $dispatcher->listen(SendNotificationsEvent::class, static function (SendNotificationsEvent $event) use (&$seen): void {
            $event->isValid = false;
            $seen[] = 'notify';
        });

        $form = $this->createMock(Form::class);

        $ajax = $dispatcher->dispatch(new PrepareAjaxResponsePayloadEvent($form, []));
        $ret = $dispatcher->dispatch(new ReturnUrlEvent($form, null, '/default'));

        // Avoid createMock(Submission/Mailer) — use reflection for cancelable notify phase.
        $notify = (new \ReflectionClass(SendNotificationsEvent::class))->newInstanceWithoutConstructor();
        $dispatcher->dispatch($notify);

        $this->assertSame(['ajax', 'return', 'notify'], $seen);
        $this->assertSame(['token' => 'abc'], $ajax->getPayload());
        $this->assertSame('/thanks', $ret->getReturnUrl());
        $this->assertFalse($notify->isValid);
    }
}
