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

/**
 * Read repository over {@see SavedFormModel}.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_SAVED_FORMS` (or the `FREEFORM_ELOQUENT` umbrella).
 * Writes (save / delete) stay on `SavedFormRecord`.
 */
class SavedFormRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_SAVED_FORMS';

    public const ROW_COLUMNS = [
        'id',
        'sessionId',
        'formId',
        'token',
        'payload',
        'dateCreated',
        'dateUpdated',
        'uid',
    ];

    private const INT_COLUMNS = ['id', 'formId'];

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
     * @return null|array<string, mixed>
     */
    public function findRowByFormIdAndToken(int $formId, string $token): ?array
    {
        $model = SavedFormModel::query()
            ->where('formId', $formId)
            ->where('token', $token)
            ->first(self::ROW_COLUMNS)
        ;

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowByToken(string $token): ?array
    {
        $model = SavedFormModel::query()->where('token', $token)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes): array
    {
        $model = SavedFormModel::create($attributes);

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = SavedFormModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function upsertByToken(string $token, array $attributes): array
    {
        $model = SavedFormModel::query()->where('token', $token)->first();
        if ($model) {
            $model->fill($attributes)->save();
        } else {
            $model = new SavedFormModel(array_merge($attributes, ['token' => $token]));
            $model->save();
        }

        return self::toRow($model->fresh()->getAttributes());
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
