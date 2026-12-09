<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class SubmitEvent extends CancelableEvent implements FormEventInterface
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

    public function getSubmission(): Submission
    {
        return $this->getForm()->getSubmission();
    }
}
