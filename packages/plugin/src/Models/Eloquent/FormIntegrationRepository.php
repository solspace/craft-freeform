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

/**
 * Eloquent repository for {@see FormIntegrationModel}.
 *
 * Builder persist ({@see IntegrationPersistence}) is the first wired
 * writer. Other call sites still use ActiveRecord until converted.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_FORM_INTEGRATIONS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class FormIntegrationRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_FORM_INTEGRATIONS';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'formId',
        'integrationId',
        'enabled',
        'metadata',
        'dateCreated',
        'dateUpdated',
    ];

    private const INT_COLUMNS = ['id', 'formId', 'integrationId'];
    private const BOOL_COLUMNS = ['enabled'];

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
    public function findRowByFormAndIntegration(int $formId, int $integrationId): ?array
    {
        $model = FormIntegrationModel::query()
            ->where('formId', $formId)
            ->where('integrationId', $integrationId)
            ->first(self::ROW_COLUMNS)
        ;

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * Insert or update by uid. `$attributes` are fillable columns; `metadata` must already be a JSON string
     * when non-null. `$uid` is written directly (not mass-assigned).
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function upsertByUid(string $uid, array $attributes): array
    {
        $model = FormIntegrationModel::query()->where('uid', $uid)->first();
        if ($model) {
            $model->fill($attributes)->save();
        } else {
            $model = new FormIntegrationModel($attributes);
            $model->uid = $uid;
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
        return RowNormalizer::normalize($attributes, self::ROW_COLUMNS, self::INT_COLUMNS, self::BOOL_COLUMNS);
    }
}
