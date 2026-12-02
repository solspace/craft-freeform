<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Models\Eloquent;

use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;

/**
 * Eloquent repository for {@see PaymentModel}.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_PAYMENTS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class PaymentRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_PAYMENTS';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'integrationId',
        'fieldId',
        'submissionId',
        'resourceId',
        'type',
        'amount',
        'currency',
        'status',
        'link',
        'metadata',
        'dateCreated',
        'dateUpdated',
    ];

    private const INT_COLUMNS = ['id', 'integrationId', 'fieldId', 'submissionId'];

    public static function isSupported(): bool
    {
        return EloquentFlags::isSupported();
    }

    public static function isFlagEnabled(): bool
    {
        return EloquentFlags::isFlagEnabled(self::ENV_FLAG);
    }

    public static function isAvailable(): bool
    {
        return self::isSupported() && self::isFlagEnabled();
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes, ?string $uid = null): array
    {
        $model = new PaymentModel($attributes);
        if (null !== $uid) {
            $model->uid = $uid;
        }
        $model->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = PaymentModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteById(int $id): bool
    {
        $model = PaymentModel::query()->where('id', $id)->first();
        if (!$model) {
            return false;
        }

        return (bool) $model->delete();
    }

    /**
     * Persist fillable attributes from an ActiveRecord instance (AR still validates when callers choose).
     *
     * @return null|array<string, mixed>
     */
    public function persistFromRecord(PaymentRecord $record): ?array
    {
        $attributes = [
            'integrationId' => (int) $record->integrationId,
            'fieldId' => $record->fieldId,
            'submissionId' => (int) $record->submissionId,
            'resourceId' => $record->resourceId,
            'type' => $record->type,
            'currency' => $record->currency,
            'amount' => $record->amount,
            'status' => $record->status,
            'link' => $record->link,
            'metadata' => \is_string($record->metadata) || null === $record->metadata
                ? $record->metadata
                : json_encode($record->metadata),
        ];

        return $record->id
            ? $this->updateRow((int) $record->id, $attributes)
            : $this->createRow($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public static function toRow(array $attributes): array
    {
        return RowNormalizer::normalize($attributes, self::ROW_COLUMNS, self::INT_COLUMNS);
    }
}
