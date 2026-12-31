<?php

namespace Solspace\Freeform\Http\Controllers\Cp\Concerns;

use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Support\Facades\Elements;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Records\SoftUnfinalizedFileRecord;
use Solspace\Freeform\Records\UnfinalizedFileRecord;

/**
 * Edit-page file upload / stale-asset cleanup shared by native submissions + spam allow/save.
 */
trait HandlesSubmissionEditUploads
{
    /**
     * @param array<string, mixed> $post
     */
    protected function removeStaleAssets(Submission $submission, array $post = []): void
    {
        $fields = $submission->getForm()->getLayout()->getFields(FileUploadField::class);
        foreach ($fields as $field) {
            $handle = $field->getHandle();
            $oldIds = $submission->{$handle}->getValue() ?? [];
            if (!\is_array($oldIds)) {
                $oldIds = empty($oldIds) ? [] : [$oldIds];
            }

            $postedIds = $post[$handle] ?? [];

            $staleIds = array_diff($oldIds, $postedIds);

            foreach ($staleIds as $id) {
                try {
                    Elements::deleteElementById((int) $id, Asset::class, hardDelete: true);
                } catch (\Exception) {
                }
            }
        }

        $tableFields = $submission->getForm()->getLayout()->getFields(TableField::class);
        foreach ($tableFields as $field) {
            if (!$field->hasFileUploadColumns()) {
                continue;
            }

            $handle = $field->getHandle();
            $oldValue = $submission->{$handle}->getValue() ?? [];
            $postedValue = $post[$handle] ?? [];

            $oldIds = $this->extractTableFileAssetIds($field, $oldValue);
            $postedIds = $this->extractTableFileAssetIds($field, $postedValue);

            $staleIds = array_diff($oldIds, $postedIds);
            foreach ($staleIds as $id) {
                try {
                    Elements::deleteElementById((int) $id, Asset::class, hardDelete: true);
                } catch (\Exception) {
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $post
     *
     * @return array<string, mixed>
     */
    protected function uploadAndAddFiles(Form $form, array $post = []): array
    {
        $uploadFields = $form->getLayout()->getFields(FileUploadField::class);

        foreach ($uploadFields as $field) {
            $response = Freeform::getInstance()->files->uploadFile($field, $form);
            if ($response) {
                if ($response->getAssetIds()) {
                    $handle = $field->getHandle();
                    if (isset($post[$handle])) {
                        if (!\is_array($post[$handle])) {
                            $post[$handle] = [$post[$handle]];
                        }

                        $post[$handle] = array_merge($post[$handle], $response->getAssetIds());
                    } else {
                        $post[$handle] = $response->getAssetIds();
                    }

                    $assetIds = $post[$handle];
                    $records = UnfinalizedFileRecord::softAvailable()
                        ? SoftUnfinalizedFileRecord::findAll(['assetId' => $assetIds])
                        : UnfinalizedFileRecord::findAll(['assetId' => $assetIds]);
                    foreach ($records as $record) {
                        $record->delete();
                    }
                }
            }
        }

        $tableFields = $form->getLayout()->getFields(TableField::class);
        foreach ($tableFields as $tableField) {
            if (!$tableField->hasFileUploadColumns()) {
                continue;
            }

            $handle = $tableField->getHandle();
            if (!isset($_FILES[$handle])) {
                continue;
            }

            if (!isset($post[$handle]) || !\is_array($post[$handle])) {
                $post[$handle] = [];
            }

            $fileColumns = $this->getTableFileColumns($tableField);
            if (empty($fileColumns)) {
                continue;
            }

            $rows = $_FILES[$handle]['name'] ?? [];
            if (!\is_array($rows)) {
                continue;
            }

            foreach ($rows as $rowIndex => $rowData) {
                if (!\is_array($rowData)) {
                    continue;
                }

                foreach ($fileColumns as $columnIndex => $metadata) {
                    $uploadedFiles = Freeform::getInstance()->files->getTableCellUploadedFiles(
                        $handle,
                        (int) $rowIndex,
                        (int) $columnIndex
                    );
                    if (empty($uploadedFiles)) {
                        continue;
                    }

                    $assetIds = [];
                    foreach ($uploadedFiles as $uploadedFile) {
                        $response = Freeform::getInstance()->files->uploadTableCellFile(
                            $uploadedFile,
                            $form,
                            (int) $metadata['assetSourceId'],
                            $metadata['uploadLocation'] ?? null,
                            $tableField->allowsAdvancedUploadLocationTwig(),
                        );

                        if ($response->getAssetIds()) {
                            $assetIds = array_merge($assetIds, $response->getAssetIds());
                        }
                    }

                    if (empty($assetIds)) {
                        continue;
                    }

                    $existingValue = $post[$handle][$rowIndex][$columnIndex] ?? [];
                    if (!\is_array($existingValue)) {
                        $existingValue = empty($existingValue) ? [] : [$existingValue];
                    }

                    $post[$handle][$rowIndex][$columnIndex] = array_values(array_unique(array_merge($existingValue, $assetIds)));

                    $records = UnfinalizedFileRecord::softAvailable()
                        ? SoftUnfinalizedFileRecord::findAll(['assetId' => $assetIds])
                        : UnfinalizedFileRecord::findAll(['assetId' => $assetIds]);
                    foreach ($records as $record) {
                        $record->delete();
                    }
                }
            }
        }

        return $post;
    }

    /**
     * @return array<int, array{assetSourceId: int, uploadLocation: mixed}>
     */
    private function getTableFileColumns(TableField $field): array
    {
        $columns = [];
        foreach ($field->getTableLayout() as $index => $column) {
            if (TableField::COLUMN_TYPE_FILE !== ($column->type ?? null)) {
                continue;
            }

            $metadata = \is_array($column->metadata ?? null) ? $column->metadata : [];
            $assetSourceId = (int) ($metadata['assetSourceId'] ?? 0);
            if ($assetSourceId < 1) {
                continue;
            }

            $columns[$index] = [
                'assetSourceId' => $assetSourceId,
                'uploadLocation' => $metadata['uploadLocation'] ?? null,
            ];
        }

        return $columns;
    }

    /**
     * @return list<int>
     */
    private function extractTableFileAssetIds(TableField $field, mixed $value): array
    {
        if (!\is_array($value) || !$field->hasFileUploadColumns()) {
            return [];
        }

        $fileColumnIndexes = [];
        foreach ($field->getTableLayout() as $index => $column) {
            if (TableField::COLUMN_TYPE_FILE === ($column->type ?? null)) {
                $fileColumnIndexes[] = $index;
            }
        }

        if (empty($fileColumnIndexes)) {
            return [];
        }

        $ids = [];
        foreach ($value as $row) {
            if (!\is_array($row)) {
                continue;
            }

            foreach ($fileColumnIndexes as $columnIndex) {
                $cellValue = $row[$columnIndex] ?? [];
                if (!\is_array($cellValue)) {
                    $cellValue = empty($cellValue) ? [] : [$cellValue];
                }

                foreach ($cellValue as $item) {
                    if (\is_scalar($item) && is_numeric((string) $item)) {
                        $id = (int) $item;
                        if ($id > 0) {
                            $ids[] = $id;
                        }
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
