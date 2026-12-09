<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;

/**
 * Freeform-owned cancelable event (no Yii base). Prefer phase subclasses for listening.
 */
class ValidationEvent extends CancelableEvent implements FormEventInterface
{
    private bool $validationOverride = false;

    public function __construct(private Form $form) {}

    public function setValidationOverride(bool $value): self
    {
        $this->validationOverride = $value;
        $this->isValid = false;

        return $this;
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getValidationOverride(): bool
    {
        return $this->validationOverride;
    }

    public function fields(): array
    {
        return ['form', 'validationOverride'];
    }
}
