<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use GuzzleHttp\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Integrations\AI\AiModelNotices;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Integrations\APIIntegration;
use Solspace\Freeform\Services\Integrations\ConnectionCheckRunner;
use Solspace\Freeform\Services\Integrations\IntegrationFormImpact;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\Integrations\IntegrationStatusService;
use Solspace\Freeform\Services\Integrations\ProviderUpdatesFeed;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class IntegrationStatusController
{
    use AuthorizesFreeformRequests;
    use RespondsWithSerializedJson;

    public const STATUS_UNAUTHORIZED = 'unauthorized';
    public const STATUS_PENDING = 'pending';
    public const STATUS_AUTHORIZED = 'authorized';
    public const STATUS_ERROR = 'error';

    public function __construct(
        private readonly IntegrationsService $integrations,
        private readonly ConnectionCheckRunner $checks,
    ) {}

    public function __invoke(int $id): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $integration = $this->integrations->getById($id);
        $integrationObject = $integration?->getIntegrationObject();
        if (!$integrationObject instanceof APIIntegration) {
            throw new NotFoundHttpException('Integration not found');
        }

        $result = $this->checks->run($integration, $integrationObject);
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE)) {
            unset($result['connectionErrorSummary'], $result['authorizationRequired']);
            $result['errors'] = null;
        }

        return $this->jsonPayload($result)->header('Cache-Control', 'no-store, private');
    }

    public function notices(IntegrationStatusService $service): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        return $this->serializedJson([
            'registry' => AiModelNotices::registry(),
            'saved' => $service->getNotices(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function affectedForms(Request $request, IntegrationFormImpact $impact): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $post = $request->post();
        $positiveId = static fn ($id): bool => \is_int($id) && $id > 0;
        if (true === ($post['list'] ?? null)) {
            $ids = array_filter((array) ($post['integrationIds'] ?? []), $positiveId);
            $result = ['forms' => $impact->listAffectedForms($ids)];
        } else {
            $groups = [];
            foreach (['configured', 'attention', 'upcoming'] as $group) {
                $groups[$group] = array_filter((array) ($post[$group] ?? []), $positiveId);
            }

            $result = $impact->countByGroup($groups);
        }

        return $this->jsonPayload($result)->header('Cache-Control', 'no-store, private');
    }

    public function providerUpdates(): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $feed = new ProviderUpdatesFeed(Cache::store(), new Client());

        return $this->jsonPayload([
            'archive' => ProviderUpdatesFeed::ARCHIVE_URL,
            'enabled' => true,
            'updates' => $feed->getUpdates(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * @param null|list<string> $errors
     *
     * @return array{status: string, errors: null|list<string>}
     */
    public static function payload(string $status, ?array $errors = null): array
    {
        return ['status' => $status, 'errors' => $errors];
    }

    public static function connectionStatus(bool $connected): string
    {
        return $connected ? self::STATUS_AUTHORIZED : self::STATUS_UNAUTHORIZED;
    }

    /**
     * The provider's response body is more useful than Guzzle's generic message, when there is one.
     */
    public static function errorMessage(string $message, ?string $responseBody): string
    {
        return null !== $responseBody && '' !== $responseBody ? $responseBody : $message;
    }
}
