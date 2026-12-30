<?php

namespace Solspace\Freeform\Bundles\Persistence;

use craft\db\ActiveRecord;
use craft\helpers\StringHelper;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\controllers\api\FormsController;
use Solspace\Freeform\Events\Fields\RemoveFieldRecordEvent;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormLayoutRecord;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\Form\FormRowRecord;
use yii\base\Event;

class LayoutPersistence extends FeatureBundle
{
    public const EVENT_REMOVE_FIELD = 'remove-field';

    private array $cache = [];
    private array $rowContents = [];

    public function __construct(
        private PropertyProvider $propertyProvider,
    ) {
        Event::on(
            FormsController::class,
            FormsController::EVENT_UPSERT_FORM,
            [$this, 'handleLayoutSave']
        );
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

        $metadata = [];
        foreach ($fields as $index => $field) {
            if (!empty($field->typeClass)) {
                $field->uid ??= StringHelper::UUID();
                $metadata[$index] = FieldMetadata::validate($this->propertyProvider, $field, $event);
            }
        }
        if ($event->hasErrors()) {
            return;
        }

        $this->saveLayouts($form, $layouts);
        $this->savePages($form, $pages, $event);
        $this->saveRows($form, $rows);
        $this->saveFields($form, $fields, $metadata, $event);

        $this->cleanupOrphans();
    }

    private function saveLayouts(Form $form, array $data): void
    {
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

    private function savePages(Form $form, array $data, PersistFormEvent $event): void
    {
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

    private function saveRows(Form $form, array $data): void
    {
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

    private function saveFields(Form $form, array $data, array $metadata, PersistFormEvent $event): void
    {
        [$existingRecords, $staleUids] = $this->getStarterPack($form, $data, FormFieldRecord::class);

        $handles = [];
        foreach ($data as $item) {
            if (isset($item->properties->handle)) {
                $handles[$item->uid] = $item->properties->handle;
            }
        }

        foreach ($data as $index => $item) {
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
            if (UploadLocationTwig::supports($type)) {
                $requested = $item->properties->{UploadLocationTwig::SETTING} ?? null;
                if (\is_bool($requested) && UploadLocationTwig::canChangeSetting()) {
                    $record->allowAdvancedUploadLocationTwig = $requested;
                } elseif (!$record->getIsNewRecord() && $record->type !== $type) {
                    $record->allowAdvancedUploadLocationTwig = false;
                }
            } elseif (!$record->getIsNewRecord() && $record->allowAdvancedUploadLocationTwig) {
                $record->allowAdvancedUploadLocationTwig = false;
            }
            if (PaymentFieldTwig::supports($type)) {
                $requested = $item->properties->{PaymentFieldTwig::SETTING} ?? null;
                if (\is_bool($requested) && PaymentFieldTwig::canChangeSetting()) {
                    $record->allowAdvancedPaymentTwig = $requested;
                } elseif (!$record->getIsNewRecord() && $record->type !== $type) {
                    $record->allowAdvancedPaymentTwig = false;
                }
            } elseif (!$record->getIsNewRecord() && $record->allowAdvancedPaymentTwig) {
                $record->allowAdvancedPaymentTwig = false;
            }
            $record->type = $item->typeClass;
            $properties = $metadata[$index];
            unset($properties[UploadLocationTwig::SETTING], $properties[PaymentFieldTwig::SETTING]);
            $record->metadata = $properties;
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

            $removeEvent = new RemoveFieldRecordEvent($record);
            Event::trigger($this, self::EVENT_REMOVE_FIELD, $removeEvent);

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
}
