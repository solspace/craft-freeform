<?php

namespace Solspace\Freeform\Events\Export\Notifications;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listen for the phase subclasses {@see BeforeSaveEvent} and {@see AfterSaveEvent}.
 */
class SaveEvent extends CancelableEvent
{
    public function __construct(private ExportNotificationRecord $record) {}

    public function fields(): array
    {
        return ['isValid', 'record'];
    }

    public function getRecord(): ExportNotificationRecord
    {
        return $this->record;
    }
}
