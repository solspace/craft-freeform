<?php

namespace Solspace\Freeform\Events\Notifications;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\NotificationTemplateRecord;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listen for the phase subclasses {@see BeforeSaveNotificationEvent} and {@see AfterSaveNotificationEvent}.
 */
class SaveEvent extends CancelableEvent
{
    public function __construct(
        private NotificationTemplateRecord $record,
        private bool $new = false,
    ) {}

    public function fields(): array
    {
        return ['isValid', 'record', 'new'];
    }

    public function getRecord(): NotificationTemplateRecord
    {
        return $this->record;
    }

    public function isNew(): bool
    {
        return $this->new;
    }
}
