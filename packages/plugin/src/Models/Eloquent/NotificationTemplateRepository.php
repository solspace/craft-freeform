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

use Illuminate\Database\Eloquent\Builder;
use Solspace\Freeform\Services\Notifications\NotificationDatabaseService;

/**
 * Read repository over {@see NotificationTemplateModel}.
 *
 * Returns the plain row arrays Yii's `NotificationTemplateRecord::find()` would populate a record from
 * (every column, camelCase keys, raw UTC date strings). The services hydrate
 * `NotificationTemplateRecord` via `NotificationTemplateRecord::fromRow()`, so records keep their behaviour
 * (and remain the write path).
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_NOTIFICATIONS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class NotificationTemplateRepository
{
    public const ENV_FLAG = 'FREEFORM_ELOQUENT_NOTIFICATIONS';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'formId',
        'wrapperId',
        'pdfTemplateIds',
        'name',
        'handle',
        'subject',
        'description',
        'fromName',
        'fromEmail',
        'replyToName',
        'replyToEmail',
        'cc',
        'bcc',
        'bodyHtml',
        'bodyText',
        'autoText',
        'includeAttachments',
        'presetAssets',
        'allowAdvancedTwig',
        'sortOrder',
        'dateCreated',
        'dateUpdated',
    ];

    private const INT_COLUMNS = ['id', 'formId', 'wrapperId', 'sortOrder'];
    private const BOOL_COLUMNS = ['autoText', 'includeAttachments', 'allowAdvancedTwig'];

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
     * Global (database-stored, not form-specific) templates: `formId IS NULL`, keyed by id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function globalRows(): array
    {
        return $this->indexed(NotificationTemplateModel::query()->whereNull('formId')->orderBy('id'));
    }

    /**
     * Form-specific templates: `formId IS NOT NULL`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function formSpecificRows(): array
    {
        return $this->indexed(NotificationTemplateModel::query()->whereNotNull('formId')->orderBy('id'));
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowById(int $id): ?array
    {
        $model = NotificationTemplateModel::query()->where('id', $id)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * First template with the handle (Yii's `find()->where(['handle' => …])->one()` — handles are only unique
     * per form, so this matches the legacy "first match by id" semantics).
     *
     * @return null|array<string, mixed>
     */
    public function findRowByHandle(string $handle): ?array
    {
        $model = NotificationTemplateModel::query()->where('handle', $handle)->orderBy('id')->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * Writer: inserts one template from {@see NotificationTemplateModel} `$fillable` attributes.
     * {@see NotificationDatabaseService} validates on the AR record
     * first (`&nbsp;` clean-up + before/after events), then calls this when the flag is on. The model
     * generates the UID for new templates unless the backup importer supplied one.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes, ?string $importUid = null): array
    {
        $model = new NotificationTemplateModel($attributes);
        if (null !== $importUid && '' !== $importUid) {
            $model->uid = $importUid;
        }
        $model->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * Writer (see {@see createRow()}): updates fillable attributes. Null when the id does not exist.
     *
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = NotificationTemplateModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * Writer (see {@see createRow()}): true when a row was removed.
     */
    public function deleteById(int $id): bool
    {
        return NotificationTemplateModel::query()->where('id', $id)->delete() > 0;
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

    /**
     * @return array<int, array<string, mixed>>
     */
    private function indexed(Builder $query): array
    {
        $rows = [];
        foreach ($query->get(self::ROW_COLUMNS) as $model) {
            $row = self::toRow($model->getAttributes());
            $rows[$row['id']] = $row;
        }

        return $rows;
    }
}
