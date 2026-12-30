<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Integrations\AI\xAI\EventListeners;

use GuzzleHttp\Middleware;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Integrations\AI\xAI\BasexAIIntegration;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use yii\base\Event;
use yii\queue\ExecEvent;
use yii\queue\Queue;

class xAIClientConfiguration extends FeatureBundle
{
    private const MAX_RETRY_DELAY_SECONDS = 30;

    private ?ExecEvent $queueExecution = null;

    public function __construct()
    {
        Event::on(
            IntegrationClientProvider::class,
            IntegrationClientProvider::EVENT_GET_CLIENT,
            [$this, 'configureClient']
        );
        Event::on(Queue::class, Queue::EVENT_BEFORE_EXEC, [$this, 'beginQueueJob']);
        Event::on(Queue::class, Queue::EVENT_AFTER_EXEC, [$this, 'endQueueJob']);
        Event::on(Queue::class, Queue::EVENT_AFTER_ERROR, [$this, 'endQueueJob']);
    }

    public function beginQueueJob(ExecEvent $event): void
    {
        $this->queueExecution = $event;
    }

    public function endQueueJob(): void
    {
        $this->queueExecution = null;
    }

    public function configureClient(GetAuthorizedClientEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof BasexAIIntegration) {
            return;
        }

        $event->addConfig(
            [
                'headers' => [
                    'Authorization' => 'Bearer '.$integration->getApiKey(),
                    'Content-Type' => 'application/json',
                ],
            ],
        );

        if (null === $this->queueExecution || $this->queueExecution->handled || null !== $this->queueExecution->error || $event->backgroundCheck) {
            return;
        }

        // Retry the request within the current job so earlier fields and submission actions are not replayed.
        $event->pushToStack(Middleware::retry(
            static function (int $retries, RequestInterface $request, ?ResponseInterface $response): bool {
                if (0 !== $retries || 'POST' !== $request->getMethod() || '/v1/chat/completions' !== $request->getUri()->getPath() || 429 !== $response?->getStatusCode()) {
                    return false;
                }

                $retryAfter = trim($response->getHeaderLine('Retry-After'));
                if (!ctype_digit($retryAfter) || (int) $retryAfter > self::MAX_RETRY_DELAY_SECONDS) {
                    return false;
                }

                $error = json_decode((string) $response->getBody(), true);

                return 'slow_down' === ($error['code'] ?? $error['error']['code'] ?? null);
            },
            static fn (int $retries, ResponseInterface $response): int => 1000 * (int) $response->getHeaderLine('Retry-After'),
        ), 'freeform-xai-slow-down');
    }
}
