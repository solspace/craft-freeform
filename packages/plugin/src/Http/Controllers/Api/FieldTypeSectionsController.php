<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Bundles\Fields\Types\FieldTypesProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — field type sections.
 * Legacy Yii: `GET freeform/api/fields/types/sections`.
 */
final class FieldTypeSectionsController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FieldTypesProvider $fieldTypesProvider,
    ) {}

    public function __invoke(): JsonResponse
    {
        return $this->jsonPayload($this->fieldTypesProvider->getSections());
    }
}
