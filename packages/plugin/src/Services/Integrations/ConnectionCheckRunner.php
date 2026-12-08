<?php

namespace Solspace\Freeform\Services\Integrations;

use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\RequestException;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Events\Integrations\FailedRequestEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Integrations\APIIntegration;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Models\IntegrationModel;
use Stripe\Exception\ApiErrorException;
use yii\base\Event;

class ConnectionCheckRunner
{
    public function __construct(private IntegrationClientProvider $clientProvider) {}

    public function run(IntegrationModel $model, APIIntegration $integration, bool $background = false): array
    {
        if (!$model->connectionEstablished) {
            return ['status' => 'unauthorized', 'errors' => null, 'authorizationRequired' => false];
        }

        $checkedAt = ConnectionCheckStatus::checkTimestamp();
        $backgroundModel = $background ? $model : null;
        $failure = null;
        $message = null;

        try {
            $client = $this->clientProvider->getAuthorizedClient($integration, $backgroundModel);

            try {
                $authorized = $integration->checkConnection($client);
            } catch (\Exception $exception) {
                $event = new FailedRequestEvent(null, $integration, $exception, isConnectionCheck: true, backgroundCheck: $backgroundModel);
                Event::trigger(IntegrationInterface::class, IntegrationInterface::EVENT_ON_FAILED_REQUEST, $event);

                if (!$event->isRetry()) {
                    throw $exception;
                }

                $authorized = $integration->checkConnection($this->clientProvider->getAuthorizedClient($integration, $backgroundModel));
            }

            $status = $authorized ? 'authorized' : 'unauthorized';
        } catch (\Exception $exception) {
            $failure = $exception;
            $message = $exception instanceof BadResponseException ? (string) $exception->getResponse()->getBody() : '';
            $message = $message ?: $exception->getMessage();
            $status = 'error';
        }

        $summary = $failure ? ConnectionCheckSummary::fromFailure($failure, $message) : null;
        $response = [
            'status' => $status,
            'errors' => !$background && null !== $message ? [$message] : null,
            'authorizationRequired' => 'unauthorized' === $status || ConnectionCheckSummary::requiresAuthorization($summary),
        ];
        if ($summary) {
            $response['connectionErrorSummary'] = $summary;
        }

        if ($background && 'authorized' !== $status) {
            $summary = self::confirmedBackgroundFailure($failure, $summary);
            if (!$summary) {
                return $response;
            }
        }

        try {
            // OAuth refresh may update this same model with the new credentials during the check.
            $checks = ConnectionCheckStatus::fromCraft();
            $savedStatus = 'unauthorized' === $status ? 'error' : $status;
            $savedSummary = 'unauthorized' === $status ? 'Authorization failed.' : $summary;

            $transition = $checks->record($model, $savedStatus, $savedSummary, $checkedAt);
            if ($transition) {
                $metadata = ['integrationId' => $model->id, 'failedSince' => $transition['failedSince']];
                if ('integration-error' === $transition['event']) {
                    $metadata['reasonCode'] = ActivityContext::INTEGRATION_CHECK_FAILED;
                    if ($failure) {
                        $metadata += ActivityContext::integrationFailure($failure);
                    }
                }

                Freeform::getInstance()->get('activity')->record($transition['event'], metadata: $metadata, notifyErrors: false);
            }
        } catch (\Throwable) {
            // A status-storage or logging failure does not change the provider result.
        }

        return $response;
    }

    public static function confirmedBackgroundFailure(?\Throwable $failure, ?string $summary): ?string
    {
        $httpStatus = match (true) {
            $failure instanceof RequestException => $failure->getResponse()?->getStatusCode(),
            $failure instanceof ApiErrorException => $failure->getHttpStatus(),
            $failure instanceof IntegrationException && \in_array($failure->getCode(), [401, 403], true) => $failure->getCode(),
            default => null,
        };
        if (null === $httpStatus || 429 === $httpStatus || $httpStatus >= 500) {
            return null;
        }

        if (ConnectionCheckSummary::requiresAuthorization($summary)) {
            return $summary;
        }

        return match ($httpStatus) {
            401 => 'Authorization failed.',
            403 => 'Access denied.',
            default => null,
        };
    }
}
