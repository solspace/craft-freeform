<?php

namespace Solspace\Freeform\Bundles\Persistence;

use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Models\Eloquent\FormIntegrationRepository;
use Solspace\Freeform\Models\Eloquent\IntegrationRepository;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\IntegrationRecord;

class IntegrationPersistence extends FeatureBundle
{
    public function __construct(
        private PropertyProvider $propertyProvider,
    ) {
        app(FreeformDispatcher::class)->listen(UpsertPersistFormEvent::class, [$this, 'handleIntegrationSave']);
    }

    public static function getPriority(): int
    {
        return 400;
    }

    public function handleIntegrationSave(PersistFormEvent $event): void
    {
        $integrations = $event->getPayload()->integrations ?? null;
        if (!$integrations) {
            return;
        }

        $errors = [];
        foreach ($integrations as $integration) {
            $id = $integration->id;
            $enabled = $integration->enabled ?? false;
            $values = (array) $integration->values;

            if (!$id) {
                continue;
            }

            $integrationRow = $this->loadIntegrationRow((int) $id);
            if (!$integrationRow) {
                continue;
            }

            $integrationClass = (string) $integrationRow['class'];
            $integrationMetadata = $integrationRow['metadata'] ?? null;

            /** @var null|FormIntegrationRecord $record */
            $record = FormIntegrationRecord::find()
                ->where([
                    'formId' => $event->getForm()->getId(),
                    'integrationId' => $id,
                ])
                ->one()
            ;

            $metadata = [];
            if ($record) {
                $metadata = JsonHelper::decode($record->metadata, true);
            } else {
                $record = new FormIntegrationRecord();
                $record->enabled = false;
                $record->uid = $integration->instanceUid ?? StringHelper::UUID();
                $record->formId = $event->getFormId();
                $record->integrationId = $id;
            }

            $event->addIntegrationRecord($record);

            $metadata = array_merge($metadata, $values);

            $properties = $this->propertyProvider->getEditableProperties($integrationClass);
            foreach ($properties as $property) {
                $handle = $property->handle;
                if ($property->hasFlag(IntegrationInterface::FLAG_AS_READONLY_IN_INSTANCE)) {
                    unset($metadata[$handle]);
                } elseif (isset($values[$handle]) && $property->hasFlag(IntegrationInterface::FLAG_ENCRYPTED)) {
                    $metadata[$handle] = $this->plugin()->integrations->encryptPropertyValue($property, $values[$handle]);
                }
            }

            $encodedMetadata = json_encode((object) $metadata);

            $matchEnabled = (bool) $record->enabled === (bool) $enabled;
            $matchMetadata = $encodedMetadata === $record->metadata;

            if ((bool) $record->id) {
                if ($matchEnabled && $matchMetadata) {
                    continue;
                }
            } else {
                $originalMetadata = JsonHelper::decode($integrationMetadata);
                $enabledByDefault = $originalMetadata->enabledByDefault ?? null;

                if (\is_bool($enabledByDefault)) {
                    if ($enabledByDefault === $enabled && $encodedMetadata === $originalMetadata) {
                        continue;
                    }
                } elseif (!$enabled) {
                    continue;
                }
            }

            $record->enabled = (bool) $enabled;
            $record->metadata = $encodedMetadata;

            if ($record->validate() && !$event->hasErrors()) {
                $this->persistFormIntegrationRecord($record);
            }

            if ($record->errors()->isNotEmpty()) {
                $errors[$id] = $record->getErrors();
            }
        }

        if ($errors) {
            $event->addErrorsToResponse('integrations', $errors);
        }
    }

    /**
     * @return null|array{class: string, metadata: mixed}
     */
    private function loadIntegrationRow(int $id): ?array
    {
        if (IntegrationRepository::isAvailable()) {
            $row = (new IntegrationRepository())->findRowById($id);

            return $row ? [
                'class' => (string) $row['class'],
                'metadata' => $row['metadata'],
            ] : null;
        }

        $integrationRecord = IntegrationRecord::findOne(['id' => $id]);
        if (!$integrationRecord) {
            return null;
        }

        return [
            'class' => (string) $integrationRecord->class,
            'metadata' => $integrationRecord->metadata,
        ];
    }

    /**
     * Flag-gated Eloquent write with ActiveRecord fallback. Validation already ran on the AR record.
     */
    private function persistFormIntegrationRecord(FormIntegrationRecord $record): void
    {
        if (!FormIntegrationRepository::isAvailable()) {
            $record->save(false);

            return;
        }

        $row = (new FormIntegrationRepository())->upsertByUid((string) $record->uid, [
            'formId' => (int) $record->formId,
            'integrationId' => (int) $record->integrationId,
            'enabled' => (bool) $record->enabled,
            'metadata' => \is_string($record->metadata) ? $record->metadata : json_encode($record->metadata),
        ]);

        FormIntegrationRecord::hydrateFromRow($record, $row);
    }
}
