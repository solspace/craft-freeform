<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class ReturnUrlEvent
{
    public function __construct(
        private Form $form,
        private ?Submission $submission = null,
        private ?string $returnUrl = null,
    ) {}

    public function fields(): array
    {
        return ['form', 'submission', 'returnUrl'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getSubmission(): ?Submission
    {
        return $this->submission;
    }

    public function getReturnUrl(): ?string
    {
        return $this->returnUrl;
    }

    public function setReturnUrl(?string $returnUrl = null): self
    {
        $this->returnUrl = $returnUrl;

        return $this;
    }
}
