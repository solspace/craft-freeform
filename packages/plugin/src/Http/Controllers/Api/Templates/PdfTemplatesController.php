<?php

namespace Solspace\Freeform\Http\Controllers\Api\Templates;

use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Models\Eloquent\PdfTemplateRepository;
use Solspace\Freeform\Records\PdfTemplateRecord;

/**
 * Native Craft 6 CP endpoint — PDF templates list.
 * Legacy Yii: `GET freeform/api/templates/pdf` (CP access only; parity kept).
 *
 * Reads via Eloquent when {@see PdfTemplateRepository} is available.
 */
final class PdfTemplatesController
{
    use RespondsWithSerializedJson;

    public function __invoke(): JsonResponse
    {
        [$resolved, $rows] = PdfTemplateRepository::gate()->attempt(
            static fn (PdfTemplateRepository $repository): array => $repository->allRows(),
            __METHOD__,
        );
        if ($resolved) {
            return $this->jsonPayload(self::toPayload(array_map(PdfTemplateRecord::fromRow(...), $rows)));
        }

        return $this->jsonPayload(self::toPayload(PdfTemplateRecord::find()->all()));
    }

    /**
     * @param iterable<PdfTemplateRecord> $records
     *
     * @return list<array{id: mixed, name: mixed, description: mixed}>
     */
    public static function toPayload(iterable $records): array
    {
        $payload = [];
        foreach ($records as $record) {
            $payload[] = [
                'id' => $record->id,
                'name' => $record->name,
                'description' => $record->description,
            ];
        }

        return $payload;
    }
}
