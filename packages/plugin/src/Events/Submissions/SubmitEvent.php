<?php

namespace Solspace\Freeform\Events\Submissions;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 * Prefer listening for {@see BeforeSubmitEvent} / {@see AfterSubmitEvent} phase subclasses.
 */
class SubmitEvent extends CancelableEvent
{
    public function __construct(
        private Form $form,
        private Submission $element,
    ) {}

    public function fields(): array
    {
        return ['element', 'form'];
    }

    /**
     * @deprecated Use::getSubmission() instead
     */
    public function getElement(): Submission
    {
        return $this->element;
    }

    public function getSubmission(): Submission
    {
        return $this->element;
    }

    public function getForm(): Form
    {
        return $this->form;
    }
}
