<?php

namespace Solspace\Freeform\Tests\Integrations\AI;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Events\Dispatcher;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Integrations\AI\xAI\EventListeners\xAIClientConfiguration;
use Solspace\Freeform\Integrations\AI\xAI\Versions\xAIV1;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\IntegrationModel;

#[CoversClass(xAIClientConfiguration::class)]
class XaiQueuedRetryTest extends TestCase
{
    private FreeformDispatcher $dispatcher;
    private xAIV1 $integration;
    private array $delays = [];

    protected function setUp(): void
    {
        $this->dispatcher = new FreeformDispatcher(new Dispatcher());
        new xAIClientConfiguration($this->dispatcher);
        $this->integration = $this->createPartialMock(xAIV1::class, ['getApiKey']);
        $this->integration->method('getApiKey')->willReturn('test-key');
    }

    public function testQueuedRequestUsesRetryAfterAndReturnsTheResult(): void
    {
        $job = $this->createMock(Job::class);
        $this->dispatcher->dispatch(new JobProcessing('database', $job));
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
    #[TestWith([JobProcessed::class, 'slow_down', '3', [0]])]
    #[TestWith([JobExceptionOccurred::class, 'slow_down', '3', [0]])]
    public function testFailuresPropagateAfterTheAllowedAttempts(?string $completedEvent, string $code, ?string $retryAfter, array $expectedDelays): void
    {
        $job = $this->createMock(Job::class);
        $this->dispatcher->dispatch(new JobProcessing('database', $job));
        if ($completedEvent) {
            $this->dispatcher->dispatch(JobProcessed::class === $completedEvent
                ? new JobProcessed('database', $job)
                : new JobExceptionOccurred('database', $job, new \RuntimeException()));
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
    #[TestWith(['sync job'])]
    #[TestWith(['background check'])]
    public function testOtherRequestsDoNotRetry(string $context): void
    {
        if ('foreground' !== $context) {
            $job = $this->createMock('sync job' === $context ? SyncJob::class : Job::class);
            $this->dispatcher->dispatch(new JobProcessing('database', $job));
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
        $this->dispatcher->dispatch($event);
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
