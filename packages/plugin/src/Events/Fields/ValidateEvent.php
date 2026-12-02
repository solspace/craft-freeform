<?php

namespace Solspace\Freeform\Events\Fields;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class ValidateEvent extends CancelableEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private FieldInterface $field,
    ) {}

    public function fields(): array
    {
        return ['field'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getField(): FieldInterface
    {
        return $this->field;
    }
}
