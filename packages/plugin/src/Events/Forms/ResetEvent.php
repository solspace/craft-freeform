<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 * Prefer listening for {@see BeforeResetEvent} / {@see AfterResetEvent} phase subclasses.
 */
class ResetEvent extends CancelableEvent implements FormEventInterface
{
    public function __construct(private Form $form) {}

    public function fields(): array
    {
        return ['form'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }
}
