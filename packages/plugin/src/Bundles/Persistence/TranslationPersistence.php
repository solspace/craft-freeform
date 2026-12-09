<?php

namespace Solspace\Freeform\Bundles\Persistence;

use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Eloquent\FormTranslationRepository;
use Solspace\Freeform\Records\FormTranslationRecord;

class TranslationPersistence extends FeatureBundle
{
    public function __construct(private PropertyProvider $propertyProvider)
    {
        app(FreeformDispatcher::class)->listen(UpsertPersistFormEvent::class, [$this, 'handleTranslationSave']);
    }

    public static function getPriority(): int
    {
        return 400;
    }

    public function handleTranslationSave(PersistFormEvent $event): void
    {
        if ($event->hasErrors()) {
            return;
        }

        $siteTranslations = $event->getPayload()->translations ?? null;
        if (null === $siteTranslations) {
            return;
        }

        if (FormTranslationRepository::isAvailable()) {
            $this->persistViaEloquent($event, $siteTranslations);

            return;
        }

        /** @var FormTranslationRecord[] $record */
        $existingRecords = FormTranslationRecord::find()
            ->where(['formId' => $event->getFormId()])
            ->indexBy('siteId')
            ->all()
        ;

        foreach ($siteTranslations as $siteId => $translations) {
            if (null === $translations) {
                if ($existingRecords[$siteId] ?? false) {
                    $existingRecords[$siteId]->delete();
                }

                continue;
            }

            $fieldTranslations = $translations->fields ?? [];
            foreach ($fieldTranslations as $uid => $fieldTranslation) {
                if (!$event->getFieldRecord($uid)) {
                    unset($fieldTranslations->{$uid});
                }
            }

            $translations->fields = $fieldTranslations;

            $record = $existingRecords[$siteId] ?? new FormTranslationRecord();
            $record->formId = $event->getFormId();
            $record->siteId = $siteId;
            $record->translations = json_encode($translations);
            $record->save();
        }
    }

    private function persistViaEloquent(PersistFormEvent $event, mixed $siteTranslations): void
    {
        $repository = new FormTranslationRepository();
        $formId = (int) $event->getFormId();
        $existingRows = $repository->rowsByFormIdIndexedBySiteId($formId);

        foreach ($siteTranslations as $siteId => $translations) {
            $siteId = (int) $siteId;
            if (null === $translations) {
                if (isset($existingRows[$siteId])) {
                    $repository->deleteByFormAndSite($formId, $siteId);
                }

                continue;
            }

            $fieldTranslations = $translations->fields ?? [];
            foreach ($fieldTranslations as $uid => $fieldTranslation) {
                if (!$event->getFieldRecord($uid)) {
                    unset($fieldTranslations->{$uid});
                }
            }

            $translations->fields = $fieldTranslations;

            $repository->upsertByFormAndSite($formId, $siteId, [
                'translations' => json_encode($translations),
            ]);
        }
    }
}
