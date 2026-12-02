<?php

namespace Solspace\Freeform\Events\Fields;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\Form\FormFieldRecord;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}
 * before a stale field record is removed from a layout. Set `$event->isValid = false` to skip the default deletion.
 *
 * Replaces the legacy `LayoutPersistence::EVENT_REMOVE_FIELD` Yii event.
 */
class RemoveFieldRecordEvent extends CancelableEvent
{
    public function __construct(private FormFieldRecord $record) {}

    public function getRecord(): FormFieldRecord
    {
        return $this->record;
    }
}
