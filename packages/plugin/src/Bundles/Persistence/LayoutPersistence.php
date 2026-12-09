<?php

namespace Solspace\Freeform\Bundles\Persistence;

use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Events\Fields\RemoveFieldRecordEvent;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Persistence\Record as ActiveRecord;
use Solspace\Freeform\Models\Eloquent\FormFieldRepository;
use Solspace\Freeform\Models\Eloquent\FormLayoutRepository;
use Solspace\Freeform\Models\Eloquent\FormPageRepository;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormLayoutRecord;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\Form\FormRowRecord;

class LayoutPersistence extends FeatureBundle
{
    /**
     * @deprecated 6.0.0 Listen for {@see RemoveFieldRecordEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_REMOVE_FIELD = 'remove-field';

    private array $cache = [];
    private array $rowContents = [];

    public function __construct(
        private PropertyProvider $propertyProvider,
    ) {
        app(FreeformDispatcher::class)->listen(UpsertPersistFormEvent::class, [$this, 'handleLayoutSave']);
    }

    public static function getPriority(): int
    {
        return 300;
    }

    public function handleLayoutSave(PersistFormEvent $event): void
    {
        $form = $event->getForm();
        if (!$form) {
            return;
        }

        $payload = $event->getPayload()->layout ?? null;
        if (!$payload) {
            return;
        }

        $pages = $payload->pages;
        $layouts = $payload->layouts;
        $rows = $payload->rows;
        $fields = $payload->fields;

        $this->saveLayouts($form, $layouts);
        $this->savePages($form, $pages, $event);
        $this->saveRows($form, $rows);
        $this->saveFields($form, $fields, $event);

        $this->cleanupOrphans();
    }

    private function saveLayouts(Form $form, array $data): void
    {
        if (FormLayoutRepository::isAvailable()) {
            $this->saveLayoutsViaEloquent($form, $data);

            return;
        }

        [$existingRecords, $staleUids] = $this->getStarterPack($form, $data, FormLayoutRecord::class);

        foreach ($data as $item) {
            $record = $existingRecords[$item->uid] ?? null;
            if ($record) {
                continue;
            }

            $record = new FormLayoutRecord();
            $record->formId = $form->getId();
            $record->uid = $item->uid;
            $record->save();
        }

        foreach ($staleUids as $uid) {
            $existingRecords[$uid]->delete();
        }
    }

    private function saveLayoutsViaEloquent(Form $form, array $data): void
    {
        $repository = new FormLayoutRepository();
        $formId = (int) $form->getId();
        $existingRows = $repository->layoutRowsByFormIdIndexedByUid($formId);
        $usedUIDs = [];

        foreach ($data as $item) {
            $uid = (string) ($item->uid ?? StringHelper::UUID());
            $item->uid = $uid;
            if (!isset($existingRows[$uid])) {
                $repository->upsertLayoutByUid($uid, ['formId' => $formId]);
            }
            $usedUIDs[] = $uid;
        }

        foreach (array_diff(array_keys($existingRows), $usedUIDs) as $uid) {
            $repository->deleteLayoutByUid((string) $uid);
        }

        // Refresh layout id cache for subsequent page/row writes in this request.
        unset($this->cache[FormLayoutRecord::class][$formId]);
    }

    private function savePages(Form $form, array $data, PersistFormEvent $event): void
    {
        if (FormPageRepository::isAvailable()) {
            $this->savePagesViaEloquent($form, $data, $event);

            return;
        }

        [$existingRecords, $staleUids] = $this->getStarterPack($form, $data, FormPageRecord::class);

        foreach ($data as $item) {
            $uid = $item->uid;

            $record = $existingRecords[$uid] ?? null;
            if (!$record) {
                $record = new FormPageRecord();
                $record->uid = $uid;
                $record->formId = $form->getId();
                $record->layoutId = $this->getRecordId($form, FormLayoutRecord::class, $item->layoutUid);
            }

            $record->label = $item->label;
            $record->order = $item->order;
            $record->metadata = ['buttons' => $item->buttons];

            $record->save();
            $event->addPageRecord($record);
        }

        foreach ($staleUids as $uid) {
            $existingRecords[$uid]->delete();
        }
    }

    private function savePagesViaEloquent(Form $form, array $data, PersistFormEvent $event): void
    {
        $repository = new FormPageRepository();
        $formId = (int) $form->getId();
        $existingRows = $repository->rowsByFormIdIndexedByUid($formId);
        $existingUIDs = array_keys($existingRows);
        $usedUIDs = [];

        foreach ($data as $item) {
            $uid = (string) ($item->uid ?? StringHelper::UUID());
            $item->uid = $uid;

            $layoutId = $this->getRecordId($form, FormLayoutRecord::class, $item->layoutUid);
            $existing = $existingRows[$uid] ?? null;

            $attributes = [
                'formId' => $formId,
                'layoutId' => $layoutId ?? ($existing['layoutId'] ?? null),
                'label' => $item->label,
                'order' => $item->order,
                'metadata' => json_encode(['buttons' => $item->buttons]),
            ];

            $row = $repository->upsertByUid($uid, $attributes);
            $event->addPageRecord(FormPageRecord::fromRow($row));
            $usedUIDs[] = $uid;
        }

        $staleUids = array_diff($existingUIDs, $usedUIDs);
        foreach ($staleUids as $uid) {
            FormPageRecord::deleteAll(['uid' => $uid]);
        }
    }

    private function saveRows(Form $form, array $data): void
    {
        if (FormLayoutRepository::isAvailable()) {
            $this->saveRowsViaEloquent($form, $data);

            return;
        }

        [$existingRecords, $staleUids] = $this->getStarterPack($form, $data, FormRowRecord::class);

        foreach ($data as $item) {
            $uid = $item->uid;

            $record = $existingRecords[$uid] ?? null;
            if (!$record) {
                $record = new FormRowRecord();
                $record->uid = $uid;
                $record->formId = $form->getId();
            }

            $record->layoutId = $this->getRecordId($form, FormLayoutRecord::class, $item->layoutUid);
            $record->order = $item->order;
            $record->save();

            if (!$record->hasErrors()) {
                $this->rowContents[$uid] = [];
            }
        }

        foreach ($staleUids as $uid) {
            $existingRecords[$uid]->delete();
        }
    }

    private function saveRowsViaEloquent(Form $form, array $data): void
    {
        $repository = new FormLayoutRepository();
        $formId = (int) $form->getId();
        $existingRows = $repository->formRowsByFormIdIndexedByUid($formId);
        $usedUIDs = [];

        foreach ($data as $item) {
            $uid = (string) ($item->uid ?? StringHelper::UUID());
            $item->uid = $uid;
            $layoutId = $this->getRecordId($form, FormLayoutRecord::class, $item->layoutUid);
            $existing = $existingRows[$uid] ?? null;

            $repository->upsertFormRowByUid($uid, [
                'formId' => $formId,
                'layoutId' => $layoutId ?? ($existing['layoutId'] ?? null),
                'order' => $item->order,
            ]);
            $this->rowContents[$uid] = [];
            $usedUIDs[] = $uid;
        }

        foreach (array_diff(array_keys($existingRows), $usedUIDs) as $uid) {
            $repository->deleteFormRowByUid((string) $uid);
        }

        unset($this->cache[FormRowRecord::class][$formId]);
    }

    private function saveFields(Form $form, array $data, $event): void
    {
        if (FormFieldRepository::isAvailable()) {
            $this->saveFieldsViaEloquent($form, $data, $event);

            return;
        }

        [$existingRecords, $staleUids] = $this->getStarterPack($form, $data, FormFieldRecord::class);

        $handles = [];
        foreach ($data as $item) {
            if (isset($item->properties->handle)) {
                $handles[$item->uid] = $item->properties->handle;
            }
        }

        foreach ($data as $item) {
            $uid = $item->uid;
            $type = $item->typeClass ?? null;
            if (!$type) {
                continue;
            }

            $record = $existingRecords[$uid] ?? null;
            if (!$record) {
                $record = new FormFieldRecord();
                $record->uid = $item->uid;
                $record->formId = $form->getId();
            }

            $record->rowId = $this->getRecordId($form, FormRowRecord::class, $item->rowUid);
            $record->order = $item->order ?? 0;
            $record->type = $item->typeClass;
            $record->metadata = $this->getValidatedMetadata($item, $event);
            $record->setLayoutHandles($handles);
            $record->save();

            if (!$record->hasErrors()) {
                $this->rowContents[$item->rowUid][] = $uid;
            }

            if ($record->hasErrors()) {
                $event->addErrorsToResponse(
                    'fields',
                    [$item->uid => $record->getErrors()]
                );
            } else {
                $event->addFieldRecord($record);
            }
        }

        foreach ($staleUids as $uid) {
            $record = $existingRecords[$uid];

            $removeEvent = app(FreeformDispatcher::class)->dispatch(new RemoveFieldRecordEvent($record));

            if (!$removeEvent->isValid) {
                continue;
            }

            $record->delete();
        }
    }

    private function saveFieldsViaEloquent(Form $form, array $data, PersistFormEvent $event): void
    {
        $repository = new FormFieldRepository();
        $formId = (int) $form->getId();
        $existingRows = $repository->rowsByFormIdIndexedByUid($formId);
        $existingUIDs = array_keys($existingRows);
        $usedUIDs = [];

        $handles = [];
        foreach ($data as $item) {
            if (!isset($item->uid)) {
                $item->uid = StringHelper::UUID();
            }
            if (isset($item->properties->handle)) {
                $handles[$item->uid] = $item->properties->handle;
            }
        }

        foreach ($data as $item) {
            $uid = (string) $item->uid;
            $type = $item->typeClass ?? null;
            if (!$type) {
                continue;
            }

            $record = isset($existingRows[$uid])
                ? FormFieldRecord::fromRow($existingRows[$uid])
                : new FormFieldRecord();

            if (!$record->id) {
                $record->uid = $uid;
                $record->formId = $formId;
            }

            $record->rowId = $this->getRecordId($form, FormRowRecord::class, $item->rowUid);
            $record->order = $item->order ?? 0;
            $record->type = $item->typeClass;
            $record->metadata = $this->getValidatedMetadata($item, $event);
            $record->setLayoutHandles($handles);

            if (!$record->validate()) {
                $event->addErrorsToResponse('fields', [$uid => $record->getErrors()]);
                $usedUIDs[] = $uid;

                continue;
            }

            $row = $repository->upsertByUid($uid, [
                'formId' => $formId,
                'type' => $record->type,
                'metadata' => \is_string($record->metadata) ? $record->metadata : json_encode($record->metadata),
                'rowId' => $record->rowId,
                'order' => (int) $record->order,
            ]);
            FormFieldRecord::hydrateFromRow($record, $row);

            $this->rowContents[$item->rowUid][] = $uid;
            $event->addFieldRecord($record);
            $usedUIDs[] = $uid;
        }

        $staleUids = array_diff($existingUIDs, $usedUIDs);
        foreach ($staleUids as $uid) {
            $row = $existingRows[$uid] ?? null;
            if (!$row) {
                continue;
            }

            $record = FormFieldRecord::fromRow($row);
            $removeEvent = app(FreeformDispatcher::class)->dispatch(new RemoveFieldRecordEvent($record));
            if (!$removeEvent->isValid) {
                continue;
            }

            $record->delete();
        }
    }

    private function getStarterPack(Form $form, array $data, string $recordType): array
    {
        $usedUids = array_map(static function ($item) {
            if (!isset($item->uid)) {
                $item->uid = StringHelper::UUID();
            }

            return $item->uid;
        }, $data);
        $existingRecords = $this->getRecords($recordType, $form);
        $existingUids = array_keys($existingRecords);

        $staleUids = array_diff($existingUids, $usedUids);

        return [
            $existingRecords,
            $staleUids,
        ];
    }

    /**
     * @param class-string<ActiveRecord> $recordType
     */
    private function getRecordId(Form $form, string $recordType, ?string $uid): ?int
    {
        if (null === $uid) {
            return null;
        }

        $cache = $this->cache[$recordType][$form->getId()] ?? null;
        if (!$cache) {
            $this->cache[$recordType][$form->getId()] = $recordType::find()
                ->select(['id'])
                ->where(['formId' => $form->getId()])
                ->indexBy('uid')
                ->column()
            ;
        }

        return $this->cache[$recordType][$form->getId()][$uid] ?? null;
    }

    /**
     * @param class-string<ActiveRecord> $class
     */
    private function getRecords(string $class, Form $form): array
    {
        return $class::find()
            ->where(['formId' => $form->getId()])
            ->indexBy('uid')
            ->all()
        ;
    }

    private function cleanupOrphans(): void
    {
        foreach ($this->rowContents as $rowUid => $contents) {
            if (empty($contents)) {
                FormRowRecord::deleteAll(['uid' => $rowUid]);
            }
        }
    }

    private function getValidatedMetadata(\stdClass $fieldData, PersistFormEvent $event): array
    {
        $properties = $this->propertyProvider->getEditableProperties($fieldData->typeClass);

        $metadata = [];
        foreach ($properties as $property) {
            $handle = $property->handle;
            $value = $fieldData->properties->{$handle} ?? null;

            $errors = [];
            foreach ($property->validators as $validator) {
                $errors = array_merge($errors, $validator->validate($value));
            }

            if ($errors) {
                $event->addErrorsToResponse(
                    'fields',
                    [$fieldData->uid => [$property->handle => $errors]]
                );
            }

            $metadata[$handle] = $value;
        }

        return $metadata;
    }
}
