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

use Solspace\Freeform\Services\NotesService;

/**
 * Repository over {@see SubmissionNoteModel}.
 *
 * Writers ({@see createRow} / {@see updateRow}) feed {@see NotesService}
 * when this flag is on; Yii `rules()` still run on `SubmissionNoteRecord` first.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_NOTES` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class SubmissionNoteRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_NOTES';

    public const ROW_COLUMNS = [
        'id',
        'submissionId',
        'note',
        'dateCreated',
        'dateUpdated',
        'uid',
    ];

    private const INT_COLUMNS = ['id', 'submissionId'];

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
    public function findRowBySubmissionId(int $submissionId): ?array
    {
        $model = SubmissionNoteModel::query()
            ->where('submissionId', $submissionId)
            ->first(self::ROW_COLUMNS)
        ;

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes): array
    {
        $model = SubmissionNoteModel::create($attributes);

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = SubmissionNoteModel::query()->where('id', $id)->first();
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
    public static function toRow(array $attributes): array
    {
        return RowNormalizer::normalize($attributes, self::ROW_COLUMNS, self::INT_COLUMNS);
    }
}
