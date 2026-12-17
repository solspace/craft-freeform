<?php

namespace Solspace\Freeform\Events\Forms;

use Illuminate\Http\Request;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class HeadlessRequestEvent extends CancelableEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private Request $request,
        private array $values,
        private string $intent = 'submit',
        private array $forcedFieldValues = [],
    ) {}

    public function fields(): array
    {
        return ['form', 'request', 'values', 'intent'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getRequest(): Request
    {
        return $this->request;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return $this->values;
    }

    public function hasForcedValue(string $handle): bool
    {
        return \array_key_exists($handle, $this->forcedFieldValues);
    }

    public function getIntent(): string
    {
        return $this->intent;
    }
}
