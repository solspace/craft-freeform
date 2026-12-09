<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listen for the phase subclasses {@see BeforeDeleteEvent} and {@see AfterDeleteEvent}.
 */
class DeleteEvent extends CancelableEvent implements FormEventInterface
{
    public function __construct(private Form $form) {}

    public function fields(): array
    {
        return ['isValid', 'form'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getModel(): Form
    {
        return $this->getForm();
    }
}
