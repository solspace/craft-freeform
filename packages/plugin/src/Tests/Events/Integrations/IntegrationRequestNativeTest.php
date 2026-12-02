<?php

namespace Solspace\Freeform\Tests\Events\Integrations;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Integrations\IntegrationsBundle;
use Solspace\Freeform\Bundles\Integrations\OAuth\OAuth2RefreshTokenBundle;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Integrations\FailedRequestEvent;
use Solspace\Freeform\Events\Integrations\IntegrationResponseEvent;
use Solspace\Freeform\Events\Integrations\ProcessPostedValuesEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\AI\AiBundle;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\EventListeners\PayPalErrorHandler;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(FailedRequestEvent::class)]
#[CoversClass(IntegrationResponseEvent::class)]
#[CoversClass(ProcessPostedValuesEvent::class)]
#[CoversClass(IntegrationsBundle::class)]
#[CoversClass(OAuth2RefreshTokenBundle::class)]
#[CoversClass(PayPalErrorHandler::class)]
#[CoversClass(AiBundle::class)]
class IntegrationRequestNativeTest extends TestCase
{
    private FreeformDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
    }

    public function testEventsAreNotYiiBased(): void
    {
        foreach ([FailedRequestEvent::class, IntegrationResponseEvent::class, ProcessPostedValuesEvent::class] as $class) {
            self::assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testCancelableEventsUseTheFreeformBase(): void
    {
        self::assertTrue(is_subclass_of(FailedRequestEvent::class, CancelableEvent::class));
        self::assertTrue(is_subclass_of(IntegrationResponseEvent::class, CancelableEvent::class));
        self::assertFalse(is_subclass_of(ProcessPostedValuesEvent::class, CancelableEvent::class));
    }

    public function testFailedRequestListenersShareRetryAndCancelState(): void
    {
        $integration = $this->createStub(IntegrationInterface::class);
        $exception = new \RuntimeException('Boom');

        $this->dispatcher->listen(FailedRequestEvent::class, static fn (FailedRequestEvent $event) => $event->triggerRetry());
        $this->dispatcher->listen(FailedRequestEvent::class, static function (FailedRequestEvent $event): void {
            $event->isValid = false;
        });

        $event = $this->dispatcher->dispatch(new FailedRequestEvent(null, $integration, $exception));

        self::assertTrue($event->isRetry());
        self::assertFalse($event->isValid);
        self::assertNull($event->getForm());
        self::assertSame($integration, $event->getIntegration());
        self::assertSame($exception, $event->getException());
    }

    public function testFailedRequestEventDefaultsToValidWithoutRetry(): void
    {
        $event = new FailedRequestEvent($this->createStub(Form::class), $this->createStub(IntegrationInterface::class), new \Exception());

        self::assertTrue($event->isValid);
        self::assertFalse($event->isRetry());
    }

    public function testIntegrationResponseEventExposesResponseData(): void
    {
        $integration = $this->createStub(IntegrationInterface::class);
        $seen = null;
        $this->dispatcher->listen(IntegrationResponseEvent::class, static function (IntegrationResponseEvent $event) use (&$seen): void {
            $seen = [$event->getCategory(), $event->getResponse()->getStatusCode(), $event->getResponseBodyAsString()];
        });

        $event = $this->dispatcher->dispatch(new IntegrationResponseEvent($integration, 'Lead', new Response(201, [], '{"id":1}')));

        self::assertSame(['Lead', 201, '{"id":1}'], $seen);
        self::assertSame($integration, $event->getIntegration());
        self::assertTrue($event->isValid);
        self::assertSame(['isValid', 'integration', 'category', 'response'], $event->fields());
    }

    public function testProcessPostedValuesListenersMutateValues(): void
    {
        $form = $this->createStub(Form::class);
        $this->dispatcher->listen(ProcessPostedValuesEvent::class, static fn (ProcessPostedValuesEvent $event) => $event->set('ai', 'value'));
        $this->dispatcher->listen(ProcessPostedValuesEvent::class, static fn (ProcessPostedValuesEvent $event) => $event->setValues($event->getValues() + ['extra' => 1]));

        $event = $this->dispatcher->dispatch(new ProcessPostedValuesEvent($form, null, ['name' => 'John']));

        self::assertSame(['name' => 'John', 'ai' => 'value', 'extra' => 1], $event->getValues());
        self::assertSame($form, $event->getForm());
        self::assertNull($event->getSubmission());
    }

    public function testBundlesListenOnTheNativeEvents(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new OAuth2RefreshTokenBundle($dispatcher);
        self::assertTrue($dispatcher->hasListeners(FailedRequestEvent::class));

        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new PayPalErrorHandler($dispatcher);
        self::assertTrue($dispatcher->hasListeners(FailedRequestEvent::class));

        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new AiBundle($dispatcher);
        self::assertTrue($dispatcher->hasListeners(ProcessPostedValuesEvent::class));
    }

    public function testIntegrationsBundleLogsFailuresUnlessRetryingOrCancelled(): void
    {
        $integration = $this->createStub(IntegrationInterface::class);
        $integration->method('getHandle')->willReturn('crm');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with('Boom', self::callback(
            static fn (array $context): bool => 'crm' === $context['integration'] && true === $context['activityRecorded'],
        ));
        $provider = $this->createMock(IntegrationLoggerProvider::class);
        $provider->method('getLogger')->willReturn($logger);

        $bundle = (new \ReflectionClass(IntegrationsBundle::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(IntegrationsBundle::class, 'loggerProvider'))->setValue($bundle, $provider);

        $this->dispatcher->listen(FailedRequestEvent::class, [$bundle, 'logException']);

        $retrying = new FailedRequestEvent(null, $integration, new \Exception('Retrying'));
        $retrying->triggerRetry();
        $cancelled = new FailedRequestEvent(null, $integration, new \Exception('Cancelled'));
        $cancelled->isValid = false;

        $this->dispatcher->dispatch($retrying);
        $this->dispatcher->dispatch($cancelled);
        $this->dispatcher->dispatch(new FailedRequestEvent(null, $integration, new \Exception('Boom')));
    }

    public function testFailedRequestHandlersSkipWhenAlreadyHandledOrIrrelevant(): void
    {
        // A non-401 exception must not request a retry from the OAuth refresh listener.
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new OAuth2RefreshTokenBundle($dispatcher);

        $exception = new RequestException('Server error', new Request('GET', '/'), new Response(500));
        $event = $dispatcher->dispatch(new FailedRequestEvent(null, $this->createStub(IntegrationInterface::class), $exception));

        self::assertFalse($event->isRetry());
        self::assertTrue($event->isValid);
    }
}
