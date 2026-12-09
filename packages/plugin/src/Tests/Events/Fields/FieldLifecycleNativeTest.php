<?php

namespace Solspace\Freeform\Tests\Events\Fields;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Fields\CompileFieldAttributesEvent;
use Solspace\Freeform\Events\Fields\SetParametersEvent;
use Solspace\Freeform\Events\Fields\TransformForStorageEvent;
use Solspace\Freeform\Events\Fields\TransformFromPostEvent;
use Solspace\Freeform\Events\Fields\TransformFromStorageEvent;
use Solspace\Freeform\Events\Fields\TransformValueEvent;
use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Fields\AbstractField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(TransformValueEvent::class)]
#[CoversClass(ValidateEvent::class)]
#[CoversClass(CompileFieldAttributesEvent::class)]
#[CoversClass(SetParametersEvent::class)]
class FieldLifecycleNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            TransformValueEvent::class,
            TransformFromPostEvent::class,
            TransformFromStorageEvent::class,
            TransformForStorageEvent::class,
            ValidateEvent::class,
            CompileFieldAttributesEvent::class,
            SetParametersEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testTransformPhasesAreDistinctAndCancelable(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = [];

        $dispatcher->listen(TransformFromPostEvent::class, static function (TransformFromPostEvent $event) use (&$seen): void {
            $event->setValue('from-post');
            $seen[] = 'post';
        });
        $dispatcher->listen(TransformFromStorageEvent::class, static function () use (&$seen): void {
            $seen[] = 'storage';
        });
        $dispatcher->listen(TransformForStorageEvent::class, static function (TransformForStorageEvent $event) use (&$seen): void {
            $event->isValid = false;
            $seen[] = 'for-storage';
        });
        $dispatcher->listen(ValidateEvent::class, static function (ValidateEvent $event) use (&$seen): void {
            $event->isValid = false;
            $seen[] = 'validate';
        });

        $field = $this->createMock(AbstractField::class);
        $form = $this->createMock(Form::class);

        $post = $dispatcher->dispatch(new TransformFromPostEvent($field, 'raw'));
        $dispatcher->dispatch(new TransformFromStorageEvent($field, 'stored'));
        $forStorage = $dispatcher->dispatch(new TransformForStorageEvent($field, 'out'));
        $validate = $dispatcher->dispatch(new ValidateEvent($form, $field));

        $this->assertSame(['post', 'storage', 'for-storage', 'validate'], $seen);
        $this->assertSame('from-post', $post->getValue());
        $this->assertFalse($forStorage->isValid);
        $this->assertFalse($validate->isValid);
        $this->assertTrue(is_a(TransformFromPostEvent::class, TransformValueEvent::class, true));
    }
}
