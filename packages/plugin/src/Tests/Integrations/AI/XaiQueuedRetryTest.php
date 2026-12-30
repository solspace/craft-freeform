<?php

namespace Solspace\Freeform\Tests\Integrations\AI;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Integrations\AI\xAI\EventListeners\xAIClientConfiguration;
use Solspace\Freeform\Integrations\AI\xAI\Versions\xAIV1;
use Solspace\Freeform\Models\IntegrationModel;
use yii\base\Event;
use yii\queue\ExecEvent;
use yii\queue\Queue;

#[CoversClass(xAIClientConfiguration::class)]
class XaiQueuedRetryTest extends TestCase
{
    private xAIClientConfiguration $configuration;
    private xAIV1 $integration;
    private array $delays = [];

    protected function setUp(): void
    {
        $this->configuration = new xAIClientConfiguration();
        $this->integration = $this->createPartialMock(xAIV1::class, ['getApiKey']);
        $this->integration->method('getApiKey')->willReturn('test-key');
    }

    protected function tearDown(): void
    {
        Event::off(IntegrationClientProvider::class, IntegrationClientProvider::EVENT_GET_CLIENT, [$this->configuration, 'configureClient']);
        Event::off(Queue::class, Queue::EVENT_BEFORE_EXEC, [$this->configuration, 'beginQueueJob']);
        Event::off(Queue::class, Queue::EVENT_AFTER_EXEC, [$this->configuration, 'endQueueJob']);
        Event::off(Queue::class, Queue::EVENT_AFTER_ERROR, [$this->configuration, 'endQueueJob']);
    }

    public function testQueuedRequestUsesRetryAfterAndReturnsTheResult(): void
    {
        Event::trigger(Queue::class, Queue::EVENT_BEFORE_EXEC, new ExecEvent());
        $client = $this->client([
            new Response(429, ['Retry-After' => '3'], '{"code":"slow_down"}'),
            new Response(200, [], '{"choices":[{"message":{"content":"completed"}}]}'),
        ]);

        self::assertSame('completed', $this->integration->processAiRequest($client, 'system', 'user'));
        self::assertSame([0, 3000], $this->delays);
    }

    #[TestWith([null, 'slow_down', '3', [0, 3000]])]
    #[TestWith([null, 'rate_limit_exceeded', '3', [0]])]
    #[TestWith([null, 'slow_down', null, [0]])]
    #[TestWith([null, 'slow_down', 'later', [0]])]
    #[TestWith([null, 'slow_down', '31', [0]])]
    #[TestWith([Queue::EVENT_AFTER_EXEC, 'slow_down', '3', [0]])]
    #[TestWith([Queue::EVENT_AFTER_ERROR, 'slow_down', '3', [0]])]
    public function testFailuresPropagateAfterTheAllowedAttempts(?string $completedEvent, string $code, ?string $retryAfter, array $expectedDelays): void
    {
        Event::trigger(Queue::class, Queue::EVENT_BEFORE_EXEC, new ExecEvent());
        if ($completedEvent) {
            Event::trigger(Queue::class, $completedEvent, new ExecEvent());
        }

        $response = new Response(429, null === $retryAfter ? [] : ['Retry-After' => $retryAfter], json_encode(['error' => ['code' => $code]]));
        $client = $this->client([$response, $response]);

        try {
            $this->integration->processAiRequest($client, 'system', 'user');
            self::fail('The final rate-limit response should propagate to the caller.');
        } catch (ClientException $exception) {
            self::assertSame(429, $exception->getResponse()->getStatusCode());
            self::assertSame($expectedDelays, $this->delays);
        }
    }

    #[TestWith(['foreground'])]
    #[TestWith(['cancelled job'])]
    #[TestWith(['background check'])]
    public function testOtherRequestsDoNotRetry(string $context): void
    {
        if ('foreground' !== $context) {
            $execution = new ExecEvent();
            Event::trigger(Queue::class, Queue::EVENT_BEFORE_EXEC, $execution);
            $execution->handled = 'cancelled job' === $context;
        }

        $backgroundCheck = 'background check' === $context ? new IntegrationModel() : null;
        $client = $this->client([new Response(429, ['Retry-After' => '3'], '{"code":"slow_down"}')], $backgroundCheck);

        $this->expectException(ClientException::class);

        try {
            $this->integration->processAiRequest($client, 'system', 'user');
        } finally {
            self::assertSame([0], $this->delays);
        }
    }

    private function client(array $responses, ?IntegrationModel $backgroundCheck = null): Client
    {
        $event = new GetAuthorizedClientEvent($this->integration, $backgroundCheck);
        Event::trigger(IntegrationClientProvider::class, IntegrationClientProvider::EVENT_GET_CLIENT, $event);
        $stack = $event->getStack() ?? HandlerStack::create();
        $handler = new MockHandler($responses);
        $stack->setHandler(function (RequestInterface $request, array $options) use ($handler) {
            $this->delays[] = $options['delay'] ?? 0;
            unset($options['delay']);

            return $handler($request, $options);
        });

        return new Client(array_replace($event->getConfig(), ['handler' => $stack]));
    }
}
