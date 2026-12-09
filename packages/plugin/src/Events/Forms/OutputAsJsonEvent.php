<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class OutputAsJsonEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private array $jsonObject = [],
    ) {}

    public function fields(): array
    {
        return ['form', 'json'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getJsonObject(): array
    {
        return $this->jsonObject;
    }

    public function add(string $key, $value): self
    {
        $this->jsonObject[$key] = $value;

        return $this;
    }

    public function setJsonObject(array $jsonObject): void
    {
        $this->jsonObject = $jsonObject;
    }
}
