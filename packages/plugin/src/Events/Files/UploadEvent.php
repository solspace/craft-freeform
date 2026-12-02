<?php

namespace Solspace\Freeform\Events\Files;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listen for the phase subclasses {@see BeforeUploadEvent} and {@see AfterUploadEvent}.
 * Set `$event->isValid = false` in a before-upload listener to cancel the upload.
 */
class UploadEvent extends CancelableEvent
{
    public function __construct(private FileUploadField $field) {}

    public function fields(): array
    {
        return ['isValid', 'field'];
    }

    public function getField(): FileUploadField
    {
        return $this->field;
    }
}
