<?php

namespace Solspace\Freeform\Library\Integrations\Types\Elements;

use CraftCms\Cms\Element\Element;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\AfterConnectEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\AfterValidateEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\BeforeConnectEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\BeforeValidateEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ProcessValueEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;

interface ElementIntegrationInterface extends IntegrationInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see ProcessValueEvent} via FreeformDispatcher
     */
    public const EVENT_PROCESS_VALUE = 'process-value';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeValidateEvent} via FreeformDispatcher
     */
    public const EVENT_BEFORE_VALIDATE = 'before-validate';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterValidateEvent} via FreeformDispatcher
     */
    public const EVENT_AFTER_VALIDATE = 'after-validate';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeConnectEvent} via FreeformDispatcher
     */
    public const EVENT_BEFORE_CONNECT = 'before-connect';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterConnectEvent} via FreeformDispatcher
     */
    public const EVENT_AFTER_CONNECT = 'after-connect';

    public function isConnectable(): bool;

    public function getAttributeMapping(): ?FieldMapping;

    public function getFieldMapping(): ?FieldMapping;

    public function onValidate(Form $form, Element $element): void;

    public function onBeforeConnect(Form $form, Element $element): void;

    public function onAfterConnect(Form $form, Element $element): void;

    public function buildElement(Form $form): Element;
}
