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
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Integrations\AI\xAI\BasexAIIntegration;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class xAIClientConfiguration extends FeatureBundle
{
    private const MAX_RETRY_DELAY_SECONDS = 30;

    private array $queuedJobs = [];

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        $dispatcher ??= app(FreeformDispatcher::class);
        $dispatcher->listen(GetAuthorizedClientEvent::class, [$this, 'configureClient']);
        $dispatcher->listen(JobProcessing::class, function (JobProcessing $event): void {
            if (!$event->job instanceof SyncJob) {
                $this->queuedJobs[spl_object_id($event->job)] = true;
            }
        });
        $finishJob = function (JobExceptionOccurred|JobProcessed $event): void {
            unset($this->queuedJobs[spl_object_id($event->job)]);
        };
        $dispatcher->listen(JobProcessed::class, $finishJob);
        $dispatcher->listen(JobExceptionOccurred::class, $finishJob);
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

        if (!$this->queuedJobs || $event->backgroundCheck) {
            return;
        }

        // Let the current job finish without replaying the work it already completed.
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
