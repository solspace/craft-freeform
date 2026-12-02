<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Twig\Variables\Cp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — env variable suggestions.
 * Legacy Yii: `GET freeform/api/autosuggest/env`.
 */
final class AutosuggestEnvController
{
    use RespondsWithSerializedJson;

    public function __invoke(Request $request): JsonResponse
    {
        if (!$request->expectsJson()) {
            abort(406, 'Request must accept JSON');
        }

        return $this->jsonPayload((new Cp())->getEnvSuggestions());
    }
}
