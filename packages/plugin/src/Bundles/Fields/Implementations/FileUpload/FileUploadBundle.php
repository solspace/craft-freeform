<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\FileUpload;

use Carbon\Carbon;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Support\Facades\Assets;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Form\Context\Request\EditSubmissionContext;
use Solspace\Freeform\Bundles\Form\SaveForm\Events\SaveFormEvent;
use Solspace\Freeform\Bundles\Form\Security\FormSecret;
use Solspace\Freeform\Events\Fields\TransformFromPostEvent;
use Solspace\Freeform\Events\Fields\TransformFromStorageEvent;
use Solspace\Freeform\Events\Fields\TransformValueEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Events\Submissions\RenderTableValueEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Records\SoftUnfinalizedFileRecord;
use Solspace\Freeform\Records\UnfinalizedFileRecord;

use function CraftCms\Cms\template;

class FileUploadBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        $dispatcher ??= app(FreeformDispatcher::class);
        $dispatcher->listen(AfterSubmitEvent::class, [$this, 'finalizeFiles']);
        $dispatcher->listen(TransformFromPostEvent::class, [$this, 'handleDnDPost']);
        $dispatcher->listen(TransformFromPostEvent::class, [$this, 'handleBasicUploadPost']);
        $dispatcher->listen(TransformFromStorageEvent::class, [$this, 'restorePendingUploads']);
        $dispatcher->listen(RenderTableValueEvent::class, [$this, 'renderTableValue']);
        $dispatcher->listen(SaveFormEvent::class, [$this, 'prolongUnfinalizedAssets']);
    }

    public function prolongUnfinalizedAssets(SaveFormEvent $event): void
    {
        $settingsModel = Freeform::getInstance()->settings->getSettingsModel();

        $saveTimeDays = $settingsModel->saveFormTtl;
        $newDate = new Carbon('now +'.$saveTimeDays.' days', 'UTC');

        $form = $event->getForm();

        $records = $this->getUnfinalizedFileRecords($form);
        foreach ($records as $record) {
            $record->dateCreated = $newDate;
            $record->dateUpdated = $newDate;
            $record->save();
        }
    }

    public function finalizeFiles(SubmitEvent $event): void
    {
        $form = $event->getForm();

        // Handle only finished forms
        if (!$event->getForm()->isFinished()) {
            return;
        }

        $records = $this->getUnfinalizedFileRecords($form);
        foreach ($records as $record) {
            $record->delete();
        }
    }

    public function handleBasicUploadPost(TransformValueEvent $event): void
    {
        $field = $event->getField();
        if ($event->isFromSubmission() || !$field instanceof FileUploadField || $field instanceof FileDragAndDropField) {
            return;
        }

        $event->setValue($field->getValue());
    }

    public function handleDnDPost(TransformValueEvent $event): void
    {
        $field = $event->getField();
        if ($event->isFromSubmission() || !$field instanceof FileDragAndDropField) {
            return;
        }

        $references = $event->getValue();
        $event->setValue($this->filterUploadReferences($field, \is_array($references) ? $references : [], true));
    }

    public function restorePendingUploads(TransformValueEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof FileUploadField) {
            return;
        }

        $event->setValue($this->filterUploadReferences($field, (array) $event->getValue()));
    }

    public function renderTableValue(RenderTableValueEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof FileUploadField) {
            return;
        }

        $output = '<div class="inline-chips">';
        foreach ($field->getValue() as $assetId) {
            $asset = Assets::getAssetById((int) $assetId);

            if ($asset) {
                $output .= template('freeform/_components/fields/file.html', ['asset' => $asset]);
            }
        }
        $output .= '</div>';

        $event->setOutput($output);
    }

    private function filterUploadReferences(FileUploadField $field, array $references, bool $allowUids = false): array
    {
        if (!$references) {
            return [];
        }

        $form = $field->getForm();
        $secrets = FormSecret::getUploadSecrets($form);
        $allowedIds = [];
        if ($secrets) {
            $allowedIds = DB::table('freeform_unfinalized_files')
                ->where('fieldHandle', $field->getHandle())
                ->whereIn('formToken', $secrets)
                ->pluck('assetId')
                ->all()
            ;
        }

        $submission = $form->getSubmission();
        $editToken = EditSubmissionContext::getToken($form);
        if ($submission?->getId() && $editToken && $editToken === $submission->token && (int) $submission->formId === $form->getId()) {
            $parent = $field->getParentField();
            if ($parent instanceof RepeaterField) {
                $storedRepeater = clone $parent;
                $storedRepeater->setValue($submission->getFormFieldValue($parent));
                $allowedIds = array_merge($allowedIds, (array) $storedRepeater->getItemUploadField($field->getHandle())?->getValue());
            } else {
                $allowedIds = array_merge($allowedIds, (array) $submission->getFormFieldValue($field));
            }
        }

        if (!$allowedIds) {
            return [];
        }

        $allowedIds = array_fill_keys(array_map('intval', $allowedIds), true);
        $ids = [];
        foreach ($references as $reference) {
            if (\is_int($reference) || (\is_string($reference) && ctype_digit($reference))) {
                $id = (int) $reference;
            } elseif ($allowUids && \is_string($reference) && StringHelper::isUUID($reference)) {
                $id = Elements::getElementByUid($reference, Asset::class)?->id;
            } else {
                continue;
            }

            if ($id && isset($allowedIds[$id])) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * @return array<int, SoftUnfinalizedFileRecord|UnfinalizedFileRecord>
     */
    private function getUnfinalizedFileRecords(Form $form): array
    {
        $assetIds = [];

        $recordClass = UnfinalizedFileRecord::softAvailable() ? SoftUnfinalizedFileRecord::class : UnfinalizedFileRecord::class;
        $records = [];
        $secrets = FormSecret::getUploadSecrets($form);

        /** @var FileUploadInterface[] $fields */
        $fields = $form->getLayout()->getFields(FileUploadField::class);
        foreach ($fields as $field) {
            if ($secrets && $field->getValue()) {
                $records = array_merge($records, $recordClass::findAll([
                    'assetId' => $field->getValue(),
                    'fieldHandle' => $field->getHandle(),
                    'formToken' => $secrets,
                ]));
            }
        }

        if ($secrets) {
            foreach ($form->getLayout()->getFields(RepeaterField::class) as $repeater) {
                foreach ($repeater->getStoredUploadFields() as $field) {
                    $records = array_merge($records, $recordClass::findAll([
                        'assetId' => $field->getValue(),
                        'fieldHandle' => $field->getHandle(),
                        'formToken' => $secrets,
                    ]));
                }
            }
        }

        /** @var TableField[] $tableFields */
        $tableFields = $form->getLayout()->getFields(TableField::class);
        foreach ($tableFields as $tableField) {
            $assetIds = array_merge($assetIds, $this->extractTableFileAssetIds($tableField));
        }

        $assetIds = array_values(array_unique(array_filter(
            array_map('intval', $assetIds),
            static fn (int $id) => $id > 0
        )));

        if (empty($assetIds)) {
            return $records;
        }

        return array_merge($records, $recordClass::findAll([
            'assetId' => $assetIds,
            'fieldHandle' => null,
            'formToken' => null,
        ]));
    }

    private function extractTableFileAssetIds(TableField $field): array
    {
        if (!$field->hasFileUploadColumns()) {
            return [];
        }

        $layout = $field->getTableLayout();
        $fileColumnIndexes = [];
        foreach ($layout as $index => $column) {
            if (TableField::COLUMN_TYPE_FILE === ($column->type ?? null)) {
                $fileColumnIndexes[] = $index;
            }
        }

        if (empty($fileColumnIndexes)) {
            return [];
        }

        $assetIds = [];
        $value = $field->getValue();
        if (!\is_array($value)) {
            return [];
        }

        foreach ($value as $row) {
            if (!\is_array($row)) {
                continue;
            }

            foreach ($fileColumnIndexes as $columnIndex) {
                $cellValue = $row[$columnIndex] ?? [];
                if (!\is_array($cellValue)) {
                    if (null === $cellValue || '' === $cellValue) {
                        $cellValue = [];
                    } else {
                        $cellValue = [$cellValue];
                    }
                }

                $assetIds = array_merge($assetIds, $cellValue);
            }
        }

        return $assetIds;
    }
}
