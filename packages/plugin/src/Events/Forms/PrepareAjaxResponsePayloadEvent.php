<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class PrepareAjaxResponsePayloadEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private array $payload = [],
    ) {}

    public function fields(): array
    {
        return ['form', 'payload'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getPayload(): array
    {
        return $this->payload;
    }

    public function setPayload(array $value): self
    {
        $this->payload = $value;

        return $this;
    }

    public function add(string $key, $value): self
    {
        $this->payload[$key] = $value;

        return $this;
    }

    public function remove(string $key): self
    {
        unset($this->payload[$key]);

        return $this;
    }
}
