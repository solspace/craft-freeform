<?php

namespace Solspace\Freeform\Http\Controllers\Api\Integrations;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Integrations\Types\CRM\CRMIntegrationInterface;
use Solspace\Freeform\Services\Integrations\CrmService;

/**
 * Native Craft 6 CP endpoint — CRM integration remote fields.
 * Legacy Yii: `GET freeform/api/integrations/crm/fields/{category}?id=…&refresh=…`.
 *
 * Same lookup and payload as Yii `api/integrations/CrmController::actionFields()`; no permission gate beyond
 * CP access (parity — the builder's integration mapping UI loads this). An unknown id / non-CRM integration
 * is a 404 (Yii: 404 for a missing id, fatal for a non-CRM object).
 *
 * Dependencies: `CrmService` (ActiveRecord field cache + authorized Guzzle clients).
 */
final class CrmIntegrationsController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly BuilderIntegrationLookup $integrations,
        private readonly CrmService $crm,
    ) {}

    public function fields(Request $request, string $category): Response
    {
        $integration = $this->integrations->find($request, CRMIntegrationInterface::class);
        $fields = $this->crm->getFields($integration, $category, self::parseRefresh($request->query('refresh')));

        return $this->serializedJson(self::fieldsPayload($fields), context: []);
    }

    /**
     * @param iterable<object> $fields objects exposing getHandle/getLabel/isRequired/getType/getOptions
     *
     * @return list<array{id: string, label: string, required: bool, type: mixed, options: mixed}>
     */
    public static function fieldsPayload(iterable $fields): array
    {
        $payload = [];
        foreach ($fields as $field) {
            $payload[] = [
                'id' => $field->getHandle(),
                'label' => $field->getLabel(),
                'required' => $field->isRequired(),
                'type' => $field->getType(),
                'options' => $field->getOptions(),
            ];
        }

        return $payload;
    }

    /**
     * A positive integer id, else `null`.
     */
    public static function parseId(mixed $value): ?int
    {
        if (\is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (\is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }

    /**
     * Query flags arrive as strings (`refresh=1`, `refresh=true`); `0` / `false` / `off` / empty are "no".
     */
    public static function parseRefresh(mixed $value): bool
    {
        return filter_var($value, \FILTER_VALIDATE_BOOLEAN);
    }
}
