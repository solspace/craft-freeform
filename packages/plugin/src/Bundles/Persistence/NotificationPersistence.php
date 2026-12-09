<?php

namespace Solspace\Freeform\Bundles\Persistence;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Eloquent\FormNotificationRepository;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;
use Solspace\Freeform\Records\Form\FormNotificationRecord;

class NotificationPersistence extends FeatureBundle
{
    public function __construct(private PropertyProvider $propertyProvider)
    {
        app(FreeformDispatcher::class)->listen(UpsertPersistFormEvent::class, [$this, 'handleNotificationSave']);
    }

    public static function getPriority(): int
    {
        return 400;
    }

    public function handleNotificationSave(PersistFormEvent $event): void
    {
        if ($event->hasErrors()) {
            return;
        }

        $notifications = $event->getPayload()->notifications ?? null;
        if (null === $notifications) {
            return;
        }

        $this->validateRules($event);
        if ($event->hasErrors()) {
            return;
        }

        if (FormNotificationRepository::isAvailable()) {
            $this->persistViaEloquent($event, $notifications);

            return;
        }

        $this->persistViaActiveRecord($event, $notifications);
    }

    /**
     * @param list<object> $notifications
     */
    private function persistViaEloquent(PersistFormEvent $event, array $notifications): void
    {
        $repository = new FormNotificationRepository();
        $formId = (int) $event->getFormId();
        $existingRows = $repository->rowsByFormIdIndexedByUid($formId);
        $existingUIDs = array_keys($existingRows);
        $usedUIDs = [];

        foreach ($notifications as $notification) {
            $uid = (string) $notification->uid;
            $metadata = $this->getValidatedMetadata($notification, $event);
            $encoded = \is_string($metadata) ? $metadata : json_encode($metadata);

            $row = $repository->upsertByUid($uid, [
                'class' => $notification->className,
                'formId' => $formId,
                'enabled' => $notification->enabled ?? true,
                'metadata' => $encoded,
            ]);

            $event->addNotificationRecord(FormNotificationRecord::fromRow($row));
            $usedUIDs[] = $uid;
        }

        $deletableUIDs = array_diff($existingUIDs, $usedUIDs);
        if ($deletableUIDs) {
            DB::table('freeform_forms_notifications')
                ->whereIn('uid', $deletableUIDs)
                ->delete()
            ;
        }
    }

    /**
     * @param list<object> $notifications
     */
    private function persistViaActiveRecord(PersistFormEvent $event, array $notifications): void
    {
        /** @var FormNotificationRecord[] $existingRecords */
        $existingRecords = FormNotificationRecord::find()
            ->where(['formId' => $event->getFormId()])
            ->indexBy('uid')
            ->all()
        ;

        $usedUIDs = [];
        $existingUIDs = array_keys($existingRecords);

        $records = [];
        foreach ($notifications as $notification) {
            $uid = $notification->uid;
            $enabled = $notification->enabled ?? true;
            $className = $notification->className;

            $record = $existingRecords[$uid] ?? null;
            if (!$record) {
                $record = new FormNotificationRecord();
                $record->uid = $uid;
                $record->class = $className;
                $record->formId = $event->getFormId();
            }

            $record->enabled = $enabled;
            $record->metadata = $this->getValidatedMetadata($notification, $event);

            $records[] = $record;
            $usedUIDs[] = $record->uid;
        }

        $deletableUIDs = array_diff($existingUIDs, $usedUIDs);
        if ($deletableUIDs) {
            DB::table('freeform_forms_notifications')
                ->whereIn('uid', $deletableUIDs)
                ->delete()
            ;
        }

        foreach ($records as $record) {
            $record->save();
            $event->addNotificationRecord($record);
        }
    }

    private function validateRules(PersistFormEvent $event): void
    {
        $rules = $event->getPayload()->rules->notifications ?? null;
        if (null === $rules) {
            return;
        }

        foreach ($event->getPayload()->notifications as $notification) {
            if (!is_a($notification->className, Conditional::class, true)) {
                continue;
            }

            foreach ($rules as $rule) {
                if ($rule->uid !== ($notification->rule ?? null) || $rule->notification !== $notification->uid) {
                    continue;
                }

                foreach ($rule->conditions ?? [] as $condition) {
                    if ($event->getFieldRecord($condition->field ?? '')) {
                        continue 3;
                    }
                }
            }

            $event->addErrorsToResponse('notifications', [
                $notification->uid => ['rule' => [Freeform::t('Configure at least one condition for this notification.')]],
            ]);
        }
    }

    // TODO: Move this to a separate class and combine with the one in FieldPersistence
    private function getValidatedMetadata(\stdClass $object, PersistFormEvent $event): array
    {
        $properties = $this->propertyProvider->getEditableProperties($object->className);

        $metadata = [];
        foreach ($properties as $property) {
            $handle = $property->handle;
            $value = $object->{$handle} ?? null;

            $errors = [];
            foreach ($property->validators as $validator) {
                $errors = array_merge($errors, $validator->validate($value));
            }

            if ($errors) {
                $event->addErrorsToResponse(
                    'notifications',
                    [$object->uid => [$property->handle => $errors]]
                );
            }

            $metadata[$handle] = $value;
        }

        return $metadata;
    }
}
