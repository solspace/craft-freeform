<?php

namespace Solspace\Freeform\Tests\Events\Integrations;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\OAuth\OAuth2PKCEBundle;
use Solspace\Freeform\Bundles\Integrations\OAuth\OAuth2RefreshTokenBundle;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Integrations\AuthorizeIntegrationEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\AfterAuthorizeTokenEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\AfterRefreshTokenEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\FetchTokenEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\InitiateAuthenticationFlowEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\TokenPayloadEvent;
use Solspace\Freeform\Integrations\CRM\Keap\EventListeners\KeapTokenListener;
use Solspace\Freeform\Integrations\CRM\Keap\KeapIntegrationInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2ConnectorInterface;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2PKCEInterface;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2RefreshTokenInterface;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(InitiateAuthenticationFlowEvent::class)]
#[CoversClass(FetchTokenEvent::class)]
#[CoversClass(TokenPayloadEvent::class)]
#[CoversClass(AfterAuthorizeTokenEvent::class)]
#[CoversClass(AfterRefreshTokenEvent::class)]
#[CoversClass(AuthorizeIntegrationEvent::class)]
#[CoversClass(OAuth2PKCEBundle::class)]
#[CoversClass(OAuth2RefreshTokenBundle::class)]
#[CoversClass(KeapTokenListener::class)]
class OAuthNativeTest extends TestCase
{
    private FreeformDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
    }

    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            InitiateAuthenticationFlowEvent::class,
            FetchTokenEvent::class,
            TokenPayloadEvent::class,
            AfterAuthorizeTokenEvent::class,
            AfterRefreshTokenEvent::class,
            AuthorizeIntegrationEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testAuthorizeIntegrationEventIsFreeformCancelable(): void
    {
        $this->assertTrue(is_subclass_of(AuthorizeIntegrationEvent::class, CancelableEvent::class));
        $this->assertFalse(is_subclass_of(AuthorizeIntegrationEvent::class, \craft\events\CancelableEvent::class));
    }

    public function testPhaseEventsShareTokenPayloadBase(): void
    {
        $this->assertTrue(is_subclass_of(AfterAuthorizeTokenEvent::class, TokenPayloadEvent::class));
        $this->assertTrue(is_subclass_of(AfterRefreshTokenEvent::class, TokenPayloadEvent::class));
        $this->assertTrue((new \ReflectionClass(TokenPayloadEvent::class))->isAbstract());
    }

    public function testInitiateAuthenticationFlowPayloadIsMutable(): void
    {
        $integration = $this->createStub(OAuth2ConnectorInterface::class);

        $this->dispatcher->listen(
            InitiateAuthenticationFlowEvent::class,
            static function (InitiateAuthenticationFlowEvent $event): void {
                $event->add('scope', 'api')->add('prompt', 'consent');
            }
        );

        $event = $this->dispatcher->dispatch(
            new InitiateAuthenticationFlowEvent($integration, ['client_id' => 'abc'])
        );

        $this->assertSame($integration, $event->getIntegration());
        $this->assertSame(
            ['client_id' => 'abc', 'scope' => 'api', 'prompt' => 'consent'],
            $event->getPayload()
        );
    }

    public function testFetchTokenPayloadIsMutable(): void
    {
        $integration = $this->createStub(OAuth2ConnectorInterface::class);

        $this->dispatcher->listen(
            FetchTokenEvent::class,
            static function (FetchTokenEvent $event): void {
                $event->add('code_verifier', 'verifier');
            }
        );

        $event = $this->dispatcher->dispatch(new FetchTokenEvent($integration, ['code' => '123']));

        $this->assertSame(['code' => '123', 'code_verifier' => 'verifier'], $event->getPayload());
    }

    public function testAfterAuthorizeAndAfterRefreshAreDispatchedSeparately(): void
    {
        $integration = $this->createStub(OAuth2RefreshTokenInterface::class);
        $payload = (object) ['access_token' => 'token'];
        $calls = [];

        $this->dispatcher->listen(
            AfterAuthorizeTokenEvent::class,
            static function (AfterAuthorizeTokenEvent $event) use (&$calls): void {
                $calls[] = 'authorize';
            }
        );
        $this->dispatcher->listen(
            AfterRefreshTokenEvent::class,
            static function (AfterRefreshTokenEvent $event) use (&$calls): void {
                $calls[] = 'refresh';
            }
        );

        $authorized = $this->dispatcher->dispatch(new AfterAuthorizeTokenEvent($integration, $payload));
        $this->assertSame(['authorize'], $calls);
        $this->assertSame($payload, $authorized->getResponsePayload());
        $this->assertSame($integration, $authorized->getIntegration());

        $this->dispatcher->dispatch(new AfterRefreshTokenEvent($integration, $payload));
        $this->assertSame(['authorize', 'refresh'], $calls);
    }

    public function testAuthorizeIntegrationEventCollectsErrorsAndCancels(): void
    {
        $model = $this->createStub(IntegrationModel::class);
        $integration = $this->createStub(IntegrationInterface::class);

        $this->dispatcher->listen(
            AuthorizeIntegrationEvent::class,
            static function (AuthorizeIntegrationEvent $event): void {
                $event->addError('Nope');
                $event->isValid = false;
            }
        );

        $event = $this->dispatcher->dispatch(new AuthorizeIntegrationEvent($model, $integration));

        $this->assertTrue($event->hasErrors());
        $this->assertSame(['Nope'], $event->getErrors());
        $this->assertFalse($event->isValid);
        $this->assertSame($model, $event->getModel());
        $this->assertSame($integration, $event->getIntegration());
    }

    public function testKeapListenerAddsScopeViaDispatcher(): void
    {
        new KeapTokenListener($this->dispatcher);

        $integration = $this->createStub(KeapIntegrationInterface::class);
        $event = $this->dispatcher->dispatch(new InitiateAuthenticationFlowEvent($integration, []));

        $this->assertNotEmpty($event->getPayload());
    }

    public function testPkceBundleAddsCodeVerifierOnBeforeAuthorize(): void
    {
        new OAuth2PKCEBundle($this->dispatcher);

        $integration = $this->createStub(PkceConnector::class);
        $integration->method('getId')->willReturn(7);

        $cache = new class {
            public array $store = [];

            public function set(string $key, string $value, int $ttl): void
            {
                $this->store[$key] = $value;
            }

            public function get(string $key): ?string
            {
                return $this->store[$key] ?? null;
            }
        };

        $previous = \Craft::$app ?? null;
        $app = new \stdClass();
        $app->cache = $cache;
        \Craft::$app = $app;

        try {
            $init = $this->dispatcher->dispatch(new InitiateAuthenticationFlowEvent($integration, []));
            $this->assertSame('S256', $init->getPayload()['code_challenge_method']);
            $this->assertArrayHasKey('code_challenge', $init->getPayload());

            $fetch = $this->dispatcher->dispatch(new FetchTokenEvent($integration, ['code' => 'x']));
            $this->assertArrayHasKey('code_verifier', $fetch->getPayload());
        } finally {
            \Craft::$app = $previous;
        }
    }
}

interface PkceConnector extends OAuth2ConnectorInterface, OAuth2PKCEInterface {}
