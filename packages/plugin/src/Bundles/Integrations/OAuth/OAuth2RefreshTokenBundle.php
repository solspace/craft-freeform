<?php

namespace Solspace\Freeform\Bundles\Integrations\OAuth;

use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Events\Integrations\FailedRequestEvent;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\AfterAuthorizeTokenEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\AfterRefreshTokenEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2IssuedAtMilliseconds;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2RefreshTokenInterface;
use Solspace\Freeform\Library\Logging\FreeformLogger;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Services\Integrations\ConnectionCheckStatus;

class OAuth2RefreshTokenBundle extends FeatureBundle
{
    private const DEFAULT_TOKEN_DURATION = 3600; // 1 hour
    private const CHECK_BUFFER = 120;            // 2 minutes

    private static array $refreshedTokens = [];
    private ?\WeakMap $backgroundRefreshes = null;

    private FreeformDispatcher $dispatcher;

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        $this->dispatcher = $dispatcher ?? app(FreeformDispatcher::class);
        $this->dispatcher->listen(AfterAuthorizeTokenEvent::class, [$this, 'onFetchTokens']);
        $this->dispatcher->listen(AfterRefreshTokenEvent::class, [$this, 'onAfterRefresh']);
        $this->dispatcher->listen(GetAuthorizedClientEvent::class, [$this, 'refreshIfExpired']);
        $this->dispatcher->listen(FailedRequestEvent::class, [$this, 'forceRefresh']);
    }

    public static function getPriority(): int
    {
        return 500;
    }

    public function onFetchTokens(AfterAuthorizeTokenEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof OAuth2RefreshTokenInterface) {
            return;
        }

        $payload = $event->getResponsePayload();
        if (!isset($payload->refresh_token)) {
            throw new IntegrationException(
                Freeform::t(
                    "No 'refresh_token' present in auth response for {serviceProvider}. Enable offline-access for your app.",
                    ['serviceProvider' => $integration->getServiceProvider()]
                )
            );
        }

        $integration->setRefreshToken($payload->refresh_token);
        $integration->setIssuedAt($payload->issued_at ?? time());
        $integration->setExpiresIn($payload->expires_in ?? self::DEFAULT_TOKEN_DURATION);
    }

    public function onAfterRefresh(AfterRefreshTokenEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof OAuth2RefreshTokenInterface) {
            return;
        }

        $payload = $event->getResponsePayload();
        if (!isset($payload->access_token)) {
            throw new IntegrationException(
                Freeform::t(
                    "No 'access_token' present in refresh token response for {serviceProvider}.",
                    ['serviceProvider' => $integration->getServiceProvider()]
                )
            );
        }

        if (isset($payload->refresh_token)) {
            $integration->setRefreshToken($payload->refresh_token);
        }

        $integration->setAccessToken($payload->access_token);
        $integration->setIssuedAt($payload->issued_at ?? time());
        $integration->setExpiresIn($payload->expires_in ?? self::DEFAULT_TOKEN_DURATION);
    }

    public function refreshIfExpired(GetAuthorizedClientEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof OAuth2RefreshTokenInterface) {
            return;
        }

        $issuedAt = $integration->getIssuedAt();
        $expiresIn = $integration->getExpiresIn();

        if ($integration instanceof OAuth2IssuedAtMilliseconds) {
            $issuedAt = (int) ($issuedAt / 1000);
        }

        if ($issuedAt + $expiresIn - self::CHECK_BUFFER > time()) {
            return;
        }

        $this->refreshToken($integration, $event->backgroundCheck);
    }

    public function forceRefresh(FailedRequestEvent $event): void
    {
        if (!$event->isValid) {
            return;
        }

        $integration = $event->getIntegration();
        if (!$integration instanceof OAuth2RefreshTokenInterface) {
            return;
        }

        $exception = $event->getException();
        if (401 !== $exception->getCode()) {
            return;
        }

        $this->refreshToken($integration, $event->backgroundCheck);
        $event->triggerRetry();
    }

    private function refreshToken(OAuth2RefreshTokenInterface $integration, ?IntegrationModel $backgroundCheck): void
    {
        if ($backgroundCheck ? isset($this->backgroundRefreshes[$integration]) : \in_array($integration->getId(), self::$refreshedTokens, true)) {
            return;
        }

        $clientId = $integration->getClientId();
        $clientSecret = $integration->getClientSecret();
        $refreshToken = $integration->getRefreshToken();

        if (!$clientId || !$clientSecret || !$refreshToken) {
            throw new IntegrationException('Some or all of the configuration values are missing');
        }

        $integrationsService = Freeform::getInstance()->integrations;
        $snapshot = null;
        $model = null;
        $identity = ['id' => $integration->getId(), 'enabled' => true, 'connectionEstablished' => true];
        if ($backgroundCheck) {
            $model = $backgroundCheck;
            $snapshot = DB::table(SoftSchema::softName(IntegrationRecord::TABLE))
                ->where($identity)->value('metadata')
            ;
            if (!\is_string($snapshot) || json_decode($snapshot, true, flags: \JSON_THROW_ON_ERROR) !== $model->metadata) {
                throw new IntegrationException('The integration changed during the connection check.');
            }
        }

        $client = GuzzleHelper::client($backgroundCheck ? IntegrationClientProvider::BACKGROUND_CHECK_OPTIONS : []);

        $payload = [
            'refresh_token' => $refreshToken,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'grant_type' => 'refresh_token',
        ];

        try {
            $response = $client->post($integration->getAccessTokenUrl(), ['form_params' => $payload]);
            $responsePayload = json_decode($response->getBody(), false);

            $this->dispatcher->dispatch(new AfterRefreshTokenEvent($integration, $responsePayload));

            if ($backgroundCheck) {
                // Update token properties only, provided no other request edited or reauthorized the connection.
                $updated = clone $model;
                $integrationsService->updateModelFromIntegration($updated, $integration);
                $tokenProperties = array_flip(['accessToken', 'refreshToken', 'issuedAt', 'expiresIn']);
                $metadata = array_replace($model->metadata, array_intersect_key($updated->metadata, $tokenProperties));
                if ($metadata !== $model->metadata) {
                    $updated->metadata = $metadata;
                    DB::transaction(static function () use ($identity, $snapshot, $model, $updated, $metadata): void {
                        $saved = DB::table(SoftSchema::softName(IntegrationRecord::TABLE))
                            ->where($identity + ['class' => $model->class, 'metadata' => $snapshot])
                            ->update(['metadata' => json_encode($metadata, \JSON_THROW_ON_ERROR)])
                        ;
                        if (!$saved) {
                            throw new IntegrationException('The integration changed during the connection check.');
                        }

                        ConnectionCheckStatus::fromCraft()->carryForwardAfterTokenRefresh($model, $updated);
                    });
                    $model->metadata = $metadata;
                }
            } else {
                $model = $integrationsService->getById($integration->getId());
                $integrationsService->save($model, $integration);
            }

            if ($backgroundCheck) {
                $this->backgroundRefreshes ??= new \WeakMap();
                $this->backgroundRefreshes[$integration] = true;
            } else {
                self::$refreshedTokens[] = $integration->getId();
            }
        } catch (RequestException $e) {
            if ($backgroundCheck) {
                throw $e;
            }

            $responseBody = (string) $e->getResponse()?->getBody();

            Freeform::getInstance()->logger->getLogger(FreeformLogger::INTEGRATION)->error($responseBody, ['exception' => $e->getMessage()]);
        }
    }
}
