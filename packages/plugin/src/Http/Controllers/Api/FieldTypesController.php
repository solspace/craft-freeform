<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Fields\Types\FieldTypesProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — field types list.
 * Legacy Yii: `GET freeform/api/fields/types`.
 */
final class FieldTypesController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FieldTypesProvider $fieldTypesProvider,
    ) {}

    public function __invoke(): Response
    {
        return $this->serializedJson($this->fieldTypesProvider->getTypes());
    }
}
