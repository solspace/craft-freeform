<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\Integrations\IntegrationsService;

/**
 * Native Craft 6 CP endpoint — integrations list.
 * Legacy Yii: `GET freeform/api/integrations`.
 */
final class IntegrationsIndexController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly IntegrationsService $integrations,
    ) {}

    public function __invoke(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $result = [];
        foreach ($this->integrations->getAllIntegrations() as $integration) {
            $result[] = [
                'id' => $integration->id,
                'uid' => $integration->uid,
                'name' => $integration->name,
                'handle' => $integration->handle,
                'enabled' => $integration->enabled,
                'type' => $integration->type,
                'shortName' => $integration->getTypeDefinition()->shortName,
            ];
        }

        return $this->serializedJson($result);
    }
}
