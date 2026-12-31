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

use Solspace\Freeform\Services\Pro\ExportNotificationsService;

/**
 * Repository over {@see ExportNotificationModel}.
 *
 * Writers ({@see createRow} / {@see updateRow} / {@see deleteById}) feed
 * {@see ExportNotificationsService} when this flag is on;
 * Yii `rules()` still run on `ExportNotificationRecord` first.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_EXPORT_NOTIFICATIONS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class ExportNotificationRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_EXPORT_NOTIFICATIONS';

    public const ROW_COLUMNS = [
        'id',
        'profileId',
        'enabled',
        'name',
        'fileType',
        'fileName',
        'frequency',
        'cronExpression',
        'recipients',
        'subject',
        'message',
        'messageFormat',
        'allowAdvancedTwig',
        'dateCreated',
        'dateUpdated',
        'uid',
    ];

    private const INT_COLUMNS = ['id', 'profileId'];

    private const BOOL_COLUMNS = ['enabled', 'allowAdvancedTwig'];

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
     * @return list<array<string, mixed>>
     */
    public function allRows(): array
    {
        $rows = [];
        foreach (ExportNotificationModel::query()->orderBy('id')->get(self::ROW_COLUMNS) as $model) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowById(int $id): ?array
    {
        $model = ExportNotificationModel::query()->where('id', $id)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function activeRowsForProfile(int $profileId): array
    {
        $rows = [];
        foreach (
            ExportNotificationModel::query()
                ->where('profileId', $profileId)
                ->where('enabled', true)
                ->orderBy('id')
                ->get(self::ROW_COLUMNS) as $model
        ) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    public function namesById(): array
    {
        $names = [];
        foreach (ExportNotificationModel::query()->orderBy('id')->get(['id', 'name']) as $model) {
            $names[(int) $model->id] = (string) $model->name;
        }

        return $names;
    }

    /**
     * Full rows keyed by id (legacy `indexBy('id')->asArray()->all()` shape).
     *
     * @return array<int, array<string, mixed>>
     */
    public function allRowsById(): array
    {
        $byId = [];
        foreach ($this->allRows() as $row) {
            $byId[(int) $row['id']] = $row;
        }

        return $byId;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes): array
    {
        $model = ExportNotificationModel::create($attributes);

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = ExportNotificationModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteById(int $id): bool
    {
        $model = ExportNotificationModel::query()->where('id', $id)->first();
        if (!$model) {
            return false;
        }

        return (bool) $model->delete();
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public static function toRow(array $attributes): array
    {
        return RowNormalizer::normalize($attributes, self::ROW_COLUMNS, self::INT_COLUMNS, self::BOOL_COLUMNS);
    }
}
