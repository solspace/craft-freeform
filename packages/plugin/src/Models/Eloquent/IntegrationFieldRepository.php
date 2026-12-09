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
 * Eloquent repository for CRM / email-marketing field + list rows.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_INTEGRATION_FIELDS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class IntegrationFieldRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_INTEGRATION_FIELDS';

    public const CRM_COLUMNS = [
        'id',
        'uid',
        'integrationId',
        'category',
        'handle',
        'label',
        'type',
        'required',
        'options',
        'dateCreated',
        'dateUpdated',
    ];

    public const LIST_COLUMNS = [
        'id',
        'uid',
        'integrationId',
        'resourceId',
        'name',
        'memberCount',
        'dateCreated',
        'dateUpdated',
    ];

    public const EM_FIELD_COLUMNS = [
        'id',
        'uid',
        'mailingListId',
        'category',
        'handle',
        'label',
        'type',
        'required',
        'options',
        'dateCreated',
        'dateUpdated',
    ];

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
    public function createCrmFieldRow(array $attributes): array
    {
        $model = CrmFieldModel::create($attributes);

        return RowNormalizer::normalize($model->fresh()->getAttributes(), self::CRM_COLUMNS, ['id', 'integrationId']);
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateCrmFieldRow(int $id, array $attributes): ?array
    {
        $model = CrmFieldModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }
        $model->fill($attributes)->save();

        return RowNormalizer::normalize($model->fresh()->getAttributes(), self::CRM_COLUMNS, ['id', 'integrationId']);
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createEmailMarketingListRow(array $attributes): array
    {
        $model = EmailMarketingListModel::create($attributes);

        return RowNormalizer::normalize($model->fresh()->getAttributes(), self::LIST_COLUMNS, ['id', 'integrationId', 'memberCount']);
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateEmailMarketingListRow(int $id, array $attributes): ?array
    {
        $model = EmailMarketingListModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }
        $model->fill($attributes)->save();

        return RowNormalizer::normalize($model->fresh()->getAttributes(), self::LIST_COLUMNS, ['id', 'integrationId', 'memberCount']);
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createEmailMarketingFieldRow(array $attributes): array
    {
        $model = EmailMarketingFieldModel::create($attributes);

        return RowNormalizer::normalize($model->fresh()->getAttributes(), self::EM_FIELD_COLUMNS, ['id', 'mailingListId']);
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateEmailMarketingFieldRow(int $id, array $attributes): ?array
    {
        $model = EmailMarketingFieldModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }
        $model->fill($attributes)->save();

        return RowNormalizer::normalize($model->fresh()->getAttributes(), self::EM_FIELD_COLUMNS, ['id', 'mailingListId']);
    }
}
