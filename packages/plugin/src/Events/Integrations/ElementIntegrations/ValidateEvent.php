<?php

namespace Solspace\Freeform\Events\Integrations\ElementIntegrations;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\Types\Elements\ElementIntegrationInterface;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 *
 * Dispatched as {@see BeforeValidateEvent} and {@see AfterValidateEvent}; listen for the phase subclass.
 * Listeners receive every element integration, so they must check {@see getIntegration()}.
 */
class ValidateEvent extends CancelableEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private ElementIntegrationInterface $integration,
        private ElementInterface $element,
    ) {}

    public function fields(): array
    {
        return ['form', 'integration', 'element'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getIntegration(): ElementIntegrationInterface
    {
        return $this->integration;
    }

    public function getElement(): ElementInterface
    {
        return $this->element;
    }
}
