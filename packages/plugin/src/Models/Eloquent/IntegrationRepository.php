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

use Solspace\Freeform\Bundles\Persistence\IntegrationPersistence;
use Solspace\Freeform\Services\Integrations\IntegrationsService;

/**
 * Repository over {@see IntegrationModel}.
 *
 * `allRows()` returns the same plain rows `IntegrationsService::getQuery()` produced (with
 * `metadata` still a JSON string) so `IntegrationsService::createIntegrationModel()` is untouched.
 *
 * Writers ({@see createRow} / {@see updateRow} / {@see findRowById}) feed
 * {@see IntegrationPersistence} (read) and
 * {@see IntegrationsService::save} when this flag is on;
 * Yii `rules()` still run on `IntegrationRecord` first.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_INTEGRATIONS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class IntegrationRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_INTEGRATIONS';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'enabled',
        'legacy',
        'connectionEstablished',
        'allowAdvancedSlackTwig',
        'name',
        'handle',
        'type',
        'class',
        'metadata',
    ];

    private const INT_COLUMNS = ['id'];
    private const BOOL_COLUMNS = ['enabled', 'legacy', 'connectionEstablished', 'allowAdvancedSlackTwig'];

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
     * All integrations ordered by id, optionally of one `type`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allRows(?string $type = null): array
    {
        $query = IntegrationModel::query()->orderBy('id');
        if ($type) {
            $query->where('type', $type);
        }

        $rows = [];
        foreach ($query->get(self::ROW_COLUMNS) as $model) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
    }

    /**
     * Every distinct integration `class` that is installed (a row exists).
     *
     * @return string[]
     */
    public function installedClasses(): array
    {
        return IntegrationModel::query()
            ->whereNotNull('class')
            ->distinct()
            ->pluck('class')
            ->map(static fn ($class): string => (string) $class)
            ->values()
            ->all()
        ;
    }

    /**
     * Every distinct `type` that has at least one enabled integration.
     *
     * @return string[]
     */
    public function enabledTypes(): array
    {
        return IntegrationModel::query()
            ->where('enabled', true)
            ->distinct()
            ->pluck('type')
            ->map(static fn ($type): string => (string) $type)
            ->values()
            ->all()
        ;
    }

    /**
     * First integration row for a given `class` (id order).
     *
     * @return null|array<string, mixed>
     */
    public function findRowByClass(string $class): ?array
    {
        $model = IntegrationModel::query()->where('class', $class)->orderBy('id')->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowById(int $id): ?array
    {
        $model = IntegrationModel::query()->where('id', $id)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    public function countByClass(string $class): int
    {
        return IntegrationModel::query()->where('class', $class)->count();
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes, ?string $uid = null): array
    {
        $model = new IntegrationModel($attributes);
        if (null !== $uid && '' !== $uid) {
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
        $model = IntegrationModel::query()->where('id', $id)->first();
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
        return RowNormalizer::normalize($attributes, self::ROW_COLUMNS, self::INT_COLUMNS, self::BOOL_COLUMNS);
    }
}
