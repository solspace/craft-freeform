<?php

namespace Solspace\Freeform\Events\Forms;

use Illuminate\Http\Request;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;

/**
 * Freeform-owned cancelable event (no Yii base). Prefer phase subclasses for listening.
 */
class HandleRequestEvent extends CancelableEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private Request $request,
        private bool $lookupCall = false,
    ) {}

    public function fields(): array
    {
        return ['form', 'request'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getRequest(): Request
    {
        return $this->request;
    }

    public function isLookupCall(): bool
    {
        return $this->lookupCall;
    }
}
