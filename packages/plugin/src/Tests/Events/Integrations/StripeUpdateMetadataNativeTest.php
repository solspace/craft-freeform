<?php

namespace Solspace\Freeform\Tests\Events\Integrations;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Events\AfterUpdateMetadataEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Events\BeforeUpdateMetadataEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Events\UpdateMetadataEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Solspace\Freeform\Tests\Helpers\UsesFreeformDispatcher;
use yii\base\Event;

#[CoversClass(UpdateMetadataEvent::class)]
class StripeUpdateMetadataNativeTest extends TestCase
{
    use UsesFreeformDispatcher;

    public function testEventsAreNotYiiBasedAndPhasesExtendTheBaseEvent(): void
    {
        foreach ([UpdateMetadataEvent::class, BeforeUpdateMetadataEvent::class, AfterUpdateMetadataEvent::class] as $class) {
            self::assertFalse(is_subclass_of($class, Event::class), $class);
        }

        self::assertTrue(is_subclass_of(BeforeUpdateMetadataEvent::class, UpdateMetadataEvent::class));
        self::assertTrue(is_subclass_of(AfterUpdateMetadataEvent::class, UpdateMetadataEvent::class));
    }

    public function testBeforePhaseListenersAddMetadataButCannotOverrideMandatoryValues(): void
    {
        $form = $this->createStub(Form::class);
        $integration = $this->createStub(Stripe::class);
        $after = 0;
        $this->dispatcher->listen(BeforeUpdateMetadataEvent::class, static function (UpdateMetadataEvent $event) use ($form, $integration): void {
            self::assertSame($form, $event->getForm());
            self::assertSame($integration, $event->getIntegration());
            $event->addData('campaign', 'spring')->addData('hash', 'tampered');
            $event->addData('description', 'Custom description');
        });
        $this->dispatcher->listen(AfterUpdateMetadataEvent::class, static function () use (&$after): void {
            ++$after;
        });

        $event = $this->dispatcher->dispatch(new BeforeUpdateMetadataEvent($form, $integration, ['hash' => 'abc', 'form' => 'Contact']));

        self::assertSame(
            ['campaign' => 'spring', 'hash' => 'abc', 'description' => 'Custom description', 'form' => 'Contact'],
            $event->getCompiledMetadata(),
        );
        self::assertSame(0, $after);
    }

    public function testAfterPhaseListenersReceiveTheSubmissionMetadata(): void
    {
        $this->dispatcher->listen(AfterUpdateMetadataEvent::class, static function (UpdateMetadataEvent $event): void {
            $event->setData(['crm' => '42']);
        });

        $event = $this->dispatcher->dispatch(new AfterUpdateMetadataEvent(
            $this->createStub(Form::class),
            $this->createStub(Stripe::class),
            ['submission' => 'https://example.test/admin/freeform/submissions/9'],
        ));

        self::assertSame(
            ['crm' => '42', 'submission' => 'https://example.test/admin/freeform/submissions/9'],
            $event->getCompiledMetadata(),
        );
    }

    public function testLegacyStripeConstantsAreDeprecated(): void
    {
        foreach (['EVENT_UPDATE_PAYMENT_METADATA', 'EVENT_AFTER_UPDATE_PAYMENT_METADATA'] as $constant) {
            $doc = (new \ReflectionClassConstant(Stripe::class, $constant))->getDocComment();
            self::assertIsString($doc, $constant);
            self::assertStringContainsString('@deprecated', $doc);
        }
    }
}
