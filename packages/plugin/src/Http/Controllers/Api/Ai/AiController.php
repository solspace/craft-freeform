<?php

namespace Solspace\Freeform\Http\Controllers\Api\Ai;

use CraftCms\Cms\Support\Facades\Plugins;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Integrations\AI\SolspaceAI\BaseSolspaceAIIntegration;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoints — SolspaceAI reads.
 *
 * Legacy Yii: `GET freeform/api/ai/{solspace-ai-status,usage,plans,spend-report}`.
 * `POST ai/create-checkout-session` is ported in ({@see self::createCheckoutSession()}).
 *
 * License key via `Plugins` facade; locale via `app()->getLocale()`. Upstream HTTP uses Guzzle directly.
 */
final class AiController
{
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public const ALLOWED_CURRENCIES = ['eur', 'usd'];

    private const INTEGRATION_URL = '/integrations/ai/SolspaceAIV1';

    public function __construct(
        private readonly IntegrationsService $integrations,
    ) {}

    public function status(): JsonResponse
    {
        $this->requireAccess();

        $model = $this->integrations->getFirstEnabledSolspaceAIIntegration();

        return $this->jsonPayload(self::statusPayload($model?->id));
    }

    public function usage(): JsonResponse|Response
    {
        $this->requireAccess();

        $integration = $this->requireIntegration();

        $licenseKey = trim($this->getLicenseKey());
        if ('' === $licenseKey) {
            return $this->jsonPayload(['error' => 'License key is not configured.'], 400);
        }

        return $this->fetch(self::usageUrl($integration->getApiBaseUrl(), $licenseKey));
    }

    /**
     * Legacy ignores `start_date` / `end_date` and proxies the usage endpoint; parity kept.
     */
    public function spendReport(): JsonResponse|Response
    {
        return $this->usage();
    }

    public function plans(Request $request): JsonResponse|Response
    {
        $this->requireAccess();

        $integration = $this->requireIntegration();

        $url = self::plansUrl(
            $integration->getApiBaseUrl(),
            $this->getLocaleId(),
            $request->query('currency'),
        );

        return $this->fetch($url);
    }

    /**
     * `POST freeform/api/native/ai/create-checkout-session`.
     *
     * Same flow as Yii `AiController::actionCreateCheckoutSession()`: `success_url` / `cancel_url` come from the
     * body (form or JSON), the query string, or the JSON body; the upstream status + raw body are proxied unchanged
     * and the request is authenticated with the integration API key as a Bearer token.
     */
    public function createCheckoutSession(Request $request): JsonResponse|Response
    {
        $this->requireAccess();

        $integration = $this->requireIntegration();

        $licenseKey = trim($this->getLicenseKey());
        if ('' === $licenseKey) {
            return $this->jsonPayload(['error' => 'License key is not configured.'], 400);
        }

        $body = self::parseBody($request->getContent(), $request->headers->get('Content-Type'));
        $query = $request->query();

        $successUrl = self::firstNonEmpty($body['success_url'] ?? null, $query['success_url'] ?? null);
        $cancelUrl = self::firstNonEmpty($body['cancel_url'] ?? null, $query['cancel_url'] ?? null);
        if (null === $successUrl || null === $cancelUrl) {
            return $this->jsonPayload(['error' => 'success_url and cancel_url are required.'], 400);
        }

        $payload = self::checkoutPayload($licenseKey, $successUrl, $cancelUrl, $body);

        try {
            $response = $this->createHttpClient()->request('POST', self::checkoutUrl($integration->getApiBaseUrl()), [
                'json' => $payload,
                'headers' => self::checkoutHeaders($integration->getApiKey()),
                'http_errors' => false,
            ]);
        } catch (GuzzleException $exception) {
            return $this->jsonPayload([
                'error' => 'Failed to reach SolspaceAI.',
                'message' => $exception->getMessage(),
            ], 502);
        }

        return response((string) $response->getBody(), $response->getStatusCode(), [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public static function checkoutUrl(string $apiBaseUrl): string
    {
        return rtrim($apiBaseUrl, '/').'/freeform/create-checkout-session';
    }

    /**
     * @return array<string, string>
     */
    public static function checkoutHeaders(?string $apiKey): array
    {
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $apiKey = trim((string) $apiKey);
        if ('' !== $apiKey) {
            $headers['Authorization'] = 'Bearer '.$apiKey;
        }

        return $headers;
    }

    /**
     * Upstream payload; `null` / empty-string optional values are dropped (as Yii `array_filter`).
     *
     * @param array<int|string, mixed> $body
     *
     * @return array<string, mixed>
     */
    public static function checkoutPayload(string $licenseKey, string $successUrl, string $cancelUrl, array $body): array
    {
        return array_filter([
            'license_key' => $licenseKey,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'plan' => $body['plan'] ?? null,
            'bundle_key' => $body['bundle_key'] ?? null,
            'currency' => $body['currency'] ?? null,
        ], static fn ($value) => null !== $value && '' !== $value);
    }

    /**
     * First value that is a non-empty string (Yii used `?:` chains, i.e. any truthy value).
     */
    public static function firstNonEmpty(mixed ...$values): ?string
    {
        foreach ($values as $value) {
            if (\is_string($value) && '' !== $value) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return array{enabled: bool, url: string}
     */
    public static function statusPayload(?int $integrationId): array
    {
        $url = self::INTEGRATION_URL;
        if (null !== $integrationId) {
            $url .= '/'.$integrationId;
        }

        return [
            'enabled' => null !== $integrationId,
            'url' => $url,
        ];
    }

    public static function usageUrl(string $apiBaseUrl, string $licenseKey): string
    {
        return rtrim($apiBaseUrl, '/').'/freeform/usage?user_id='.rawurlencode($licenseKey);
    }

    public static function plansUrl(string $apiBaseUrl, string $locale, mixed $currency = null): string
    {
        $params = ['locale' => $locale];
        if (\is_string($currency) && \in_array(strtolower($currency), self::ALLOWED_CURRENCIES, true)) {
            $params['currency'] = strtolower($currency);
        }

        return rtrim($apiBaseUrl, '/').'/freeform/plans?'.http_build_query($params);
    }

    protected function createHttpClient(): Client
    {
        return new Client(['timeout' => 15]);
    }

    protected function getLicenseKey(): string
    {
        $plugin = Plugins::getPlugin('freeform');
        if (!$plugin) {
            return '';
        }

        return (string) Plugins::getPluginLicenseKey($plugin->handle);
    }

    protected function getLocaleId(): string
    {
        return (string) app()->getLocale();
    }

    private function requireAccess(): void
    {
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS)) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }

    private function requireIntegration(): BaseSolspaceAIIntegration
    {
        $model = $this->integrations->getFirstEnabledSolspaceAIIntegration();
        $integration = $model?->getIntegrationObject();

        if (!$integration instanceof BaseSolspaceAIIntegration) {
            throw new NotFoundHttpException('SolspaceAI is not enabled.');
        }

        return $integration;
    }

    /**
     * Proxies the upstream status code + raw JSON body unchanged.
     */
    private function fetch(string $url): JsonResponse|Response
    {
        try {
            $response = $this->createHttpClient()->request('GET', $url, [
                'headers' => ['Accept' => 'application/json'],
                'http_errors' => false,
            ]);
        } catch (GuzzleException $exception) {
            return $this->jsonPayload([
                'error' => 'Failed to reach SolspaceAI usage service',
                'message' => $exception->getMessage(),
            ], 502);
        }

        return response((string) $response->getBody(), $response->getStatusCode(), [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
