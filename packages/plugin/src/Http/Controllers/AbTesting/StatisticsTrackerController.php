<?php

namespace Solspace\Freeform\Http\Controllers\AbTesting;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\ABTesting\Endpoints\StatisticsTracker;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Models\Eloquent\AbTestRepository;
use Solspace\Freeform\Records\AbTests\AbTestStatisticsRecord;

/**
 * Craft 6 controller for Yii {@see StatisticsTracker}.
 *
 * Site: `POST freeform/ab-test/tracker` (anonymous; CSRF via Freeform ajax helper).
 */
final class StatisticsTrackerController
{
    use RespondsWithSerializedJson;

    private const LOCKED_STATUSES = [
        AbTestStatisticsRecord::STATUS_COMPLETED,
    ];

    public function track(Request $request): JsonResponse
    {
        $sessionId = $request->input('sessionId');
        $fieldName = $request->input('fieldName');
        $errors = $request->input('errors');

        $record = AbTestStatisticsRecord::findOne(['sessionId' => $sessionId]);
        if (!$record || \in_array($record->status, self::LOCKED_STATUSES, true)) {
            return $this->jsonPayload(['status' => 'failed']);
        }

        $record->status = AbTestStatisticsRecord::STATUS_INTERACTED;

        if ($fieldName) {
            $record->lastField = $fieldName;
        }

        if (null !== $errors) {
            $record->lastError = \json_encode($errors);
            $record->status = AbTestStatisticsRecord::STATUS_FAILED;
        }

        if (AbTestRepository::isAvailable()) {
            $row = (new AbTestRepository())->updateStatisticsRow((int) $record->id, [
                'status' => $record->status,
                'lastField' => $record->lastField,
                'lastError' => $record->lastError,
            ]);
            if ($row) {
                AbTestStatisticsRecord::hydrateFromRow($record, $row);
            }
        } else {
            $record->save();
        }

        return $this->jsonPayload(['status' => 'ok']);
    }
}
