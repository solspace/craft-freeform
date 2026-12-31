<?php

namespace Solspace\Freeform\Bundles\Persistence;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingDestination;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingUrlPolicy;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Models\Eloquent\FormIntegrationRepository;
use Solspace\Freeform\Models\Eloquent\IntegrationRepository;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\FormRecord;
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
            if (PostForwarding::class === $integrationClass) {
                $error = $this->persistPostForwarding($event, (int) $id, (bool) $enabled, $values, $integration->instanceUid ?? null);
                if ($error) {
                    $errors[$id] = $error;
                }

                continue;
            }
            unset($values[PostForwarding::ADVANCED_DESTINATIONS]);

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
                if (FormIntegrationRecord::find()->where(['uid' => $record->uid])->exists()) {
                    $errors[$id] = ['enabled' => [Freeform::t('This integration assignment belongs to another record.')]];

                    continue;
                }
                $record->formId = $event->getFormId();
                $record->integrationId = $id;
            }

            $event->addIntegrationRecord($record);

            $scope = FormTwigScope::IntegrationMappings;
            $mappingErrors = FormTwigEditing::prepareMappings(
                (array) $metadata + (array) JsonHelper::decode($integrationMetadata, true),
                $values,
                $event->getForm()->allowsLegacyTwig($scope),
                NotificationTemplateTwig::canEditAdvancedSource(),
            );
            if ($mappingErrors) {
                $errors[$id] = $mappingErrors;

                continue;
            }

            if (Slack::class === $integrationClass) {
                unset($metadata[Slack::ADVANCED_TWIG], $values[Slack::ADVANCED_TWIG]);
                if (\array_key_exists('message', $values)) {
                    $default = JsonHelper::decode($integrationMetadata, true)['message'] ?? null;
                    $saved = $metadata['message'] ?? $default;

                    try {
                        $values['message'] = Slack::prepareMessage(
                            $values['message'],
                            $saved,
                            $integrationRow['allowAdvancedSlackTwig'],
                            NotificationTemplateTwig::canEditAdvancedSource(),
                        );
                    } catch (\DomainException $exception) {
                        $errors[$id] = ['message' => [$exception->getMessage()]];

                        continue;
                    }
                    if (!\array_key_exists('message', $metadata) && $values['message'] === $default) {
                        unset($values['message']);
                    }
                }
            }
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

    /** @return array<string, list<string>> */
    private function persistPostForwarding(PersistFormEvent $event, int $id, bool $enabled, array $values, ?string $uid): array
    {
        return DB::transaction(function () use ($event, $id, $enabled, $values, $uid): array {
            $defaults = DB::table(SoftSchema::softName(IntegrationRecord::TABLE))->where('id', $id)->lockForUpdate()->first();
            $formId = $event->getFormId();
            $formQuery = DB::table(FormRecord::TABLE_STD)->where('id', $formId);
            $form = $formQuery->lockForUpdate()->first();
            if (PostForwarding::class !== ($defaults->class ?? null) || !$form) {
                return [];
            }

            $assignment = ['formId' => $formId, 'integrationId' => $id];
            $record = FormIntegrationRecord::findOne($assignment);
            $stored = (array) JsonHelper::decode($record?->metadata, true);
            $default = (array) JsonHelper::decode($defaults->metadata, true);
            $previous = PostForwardingUrlPolicy::effectiveUrl($default, $stored);
            $scope = FormRecord::ADVANCED_POST_FORWARDING;
            $approval = FormRecord::POST_FORWARDING_APPROVAL_HASH;
            $currentId = null === $form->{$scope} ? null : (int) $form->{$scope};
            $approved = PostForwardingUrlPolicy::isApproved($formId, $id, $currentId, $form->{$approval}, $previous);

            $setting = PostForwarding::ADVANCED_DESTINATIONS;
            $requested = \array_key_exists($setting, $values) ? $values[$setting] : $approved;
            if (!\is_bool($requested) || ($requested !== $approved && !PermissionHelper::isAdmin())) {
                return [$setting => [Freeform::t('Only administrators can change advanced forwarding destinations.')]];
            }

            // Keep the default inherited when the builder posts back its unchanged value.
            if (!\array_key_exists('url', $stored) && ($values['url'] ?? null) === ($default['url'] ?? '')) {
                unset($values['url']);
            }
            $source = PostForwardingUrlPolicy::effectiveUrl($default, array_replace($stored, $values));
            if (!\is_string($source)) {
                return ['url' => [Freeform::t('Enter a Post Forwarding URL as text.')]];
            }
            if ($approved && $source !== $previous && !PermissionHelper::isAdmin()) {
                return ['url' => [Freeform::t(PostForwardingUrlPolicy::EDIT_DENIED)]];
            }
            if ($enabled && !$requested && ($source !== $previous || $approved || !$record?->enabled)) {
                $error = (new PostForwardingDestination())->getConfigurationError($source);
                if ($error) {
                    return ['url' => [Freeform::t($error)]];
                }
            }
            $hash = $requested ? PostForwardingUrlPolicy::approvalHash($formId, $id, $source) : null;
            if ($requested && null === $hash) {
                return [$setting => [Freeform::t('Enter a destination URL before approving it.')]];
            }

            if (!$record) {
                $record = new FormIntegrationRecord();
                $record->setAttributes($assignment);
                $record->uid = $uid ?? StringHelper::UUID();
                if (FormIntegrationRecord::find()->where(['uid' => $record->uid])->exists()) {
                    return ['enabled' => [Freeform::t('This integration assignment belongs to another record.')]];
                }
            }
            $event->addIntegrationRecord($record);
            if ($event->hasErrors()) {
                return [];
            }

            unset($stored[$setting], $values[$setting], $stored['enabledByDefault'], $values['enabledByDefault']);
            $metadata = json_encode((object) array_replace($stored, $values), \JSON_THROW_ON_ERROR);
            $inheritsDisabled = $record->getIsNewRecord() && !$enabled && empty($default['enabledByDefault']) && '{}' === $metadata;
            if (!$inheritsDisabled && ($record->getIsNewRecord() || (bool) $record->enabled !== $enabled || $record->metadata !== $metadata)) {
                $record->enabled = $enabled;
                $record->metadata = $metadata;
                if (!$record->validate()) {
                    return $record->getErrors();
                }
                $this->persistFormIntegrationRecord($record);
            }

            if ($requested || $id === $currentId) {
                $formQuery->update([$scope => $requested ? $id : null, $approval => $hash]);
            }

            return [];
        });
    }

    /**
     * @return null|array{class: string, metadata: mixed, allowAdvancedSlackTwig: bool}
     */
    private function loadIntegrationRow(int $id): ?array
    {
        if (IntegrationRepository::isAvailable()) {
            $row = (new IntegrationRepository())->findRowById($id);

            return $row ? [
                'class' => (string) $row['class'],
                'metadata' => $row['metadata'],
                'allowAdvancedSlackTwig' => (bool) $row[Slack::ADVANCED_TWIG],
            ] : null;
        }

        $integrationRecord = IntegrationRecord::findOne(['id' => $id]);
        if (!$integrationRecord) {
            return null;
        }

        return [
            'class' => (string) $integrationRecord->class,
            'metadata' => $integrationRecord->metadata,
            'allowAdvancedSlackTwig' => (bool) $integrationRecord->allowAdvancedSlackTwig,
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
