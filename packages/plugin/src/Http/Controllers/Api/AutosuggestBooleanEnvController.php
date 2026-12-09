<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\BooleanHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;

/**
 * Native Craft 6 CP endpoint — normalized boolean env value.
 * Legacy Yii: `GET freeform/api/autosuggest/boolean-env?value=…`.
 */
final class AutosuggestBooleanEnvController
{
    use RespondsWithSerializedJson;

    public function __invoke(Request $request): JsonResponse
    {
        if (!$request->expectsJson()) {
            abort(406, 'Request must accept JSON');
        }

        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $value = $request->query('value');
        if (!\is_string($value)) {
            abort(400, 'Missing value');
        }

        // Return only the normalized boolean, never the environment variable's contents.
        return $this->jsonPayload(BooleanHelper::normalize($value));
    }
}
