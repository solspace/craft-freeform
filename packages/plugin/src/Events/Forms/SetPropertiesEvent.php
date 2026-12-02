<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class SetPropertiesEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private array $properties = [],
    ) {}

    public function fields(): array
    {
        return ['form', 'properties'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getProperties(): array
    {
        return $this->properties;
    }

    public function setProperties(array $properties): self
    {
        $this->properties = $properties;

        return $this;
    }
}
