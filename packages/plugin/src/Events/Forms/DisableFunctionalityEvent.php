<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class DisableFunctionalityEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private array|bool|null $settings = [],
    ) {}

    public function fields(): array
    {
        return ['form', 'settings'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getSettings(): array|bool|null
    {
        return $this->settings;
    }

    public function setSettings(array|bool|null $settings): self
    {
        $this->settings = $settings;

        return $this;
    }
}
