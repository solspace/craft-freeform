<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\FileUpload;

use Carbon\Carbon;
use CraftCms\Cms\Support\Facades\Assets;
use CraftCms\Cms\Support\Facades\Elements;
use Solspace\Freeform\Bundles\Form\SaveForm\Events\SaveFormEvent;
use Solspace\Freeform\Events\Fields\TransformFromPostEvent;
use Solspace\Freeform\Events\Fields\TransformValueEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Events\Submissions\RenderTableValueEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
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
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSubmitEvent::class, [$this, 'finalizeFiles'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(TransformFromPostEvent::class, [$this, 'handleDnDPost'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(TransformFromPostEvent::class, [$this, 'handleBasicUploadPost'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderTableValueEvent::class, [$this, 'renderTableValue'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SaveFormEvent::class, [$this, 'prolongUnfinalizedAssets'])
        ;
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
        if (FileUploadField::class !== $field::class) {
            return;
        }

        if (null === $event->getValue()) {
            $event->setValue($field->getValue());
        }
    }

    public function handleDnDPost(TransformValueEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof FileDragAndDropField) {
            return;
        }

        $uids = $event->getValue();
        if (!\is_array($uids)) {
            $event->setValue([]);

            return;
        }

        $ids = [];
        foreach ($uids as $uid) {
            if (StringHelper::isUUID($uid)) {
                $asset = Elements::getElementByUid($uid);
            } else {
                $asset = Assets::getAssetById($uid);
            }

            if ($asset) {
                $ids[] = $asset->id;
            }
        }

        $event->setValue($ids);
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

    /**
     * @return array<int, SoftUnfinalizedFileRecord|UnfinalizedFileRecord>
     */
    private function getUnfinalizedFileRecords(Form $form): array
    {
        $assetIds = [];

        /** @var FileUploadInterface[] $fields */
        $fields = $form->getLayout()->getFields(FileUploadField::class);
        foreach ($fields as $field) {
            $assetIds = array_merge($assetIds, $field->getValue() ?? []);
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
            return [];
        }

        return UnfinalizedFileRecord::softAvailable()
            ? SoftUnfinalizedFileRecord::findAll(['assetId' => $assetIds])
            : UnfinalizedFileRecord::findAll(['assetId' => $assetIds]);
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
