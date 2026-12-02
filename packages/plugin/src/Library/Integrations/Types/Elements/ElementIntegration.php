<?php

namespace Solspace\Freeform\Library\Integrations\Types\Elements;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\Support\Facades\Elements;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Bundles\Form\ElementEdit\ElementEditBundle;
use Solspace\Freeform\Bundles\Integrations\Elements\AddressFieldMapping;
use Solspace\Freeform\Events\Integrations\BuildMappingContextEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ProcessValueEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\BaseIntegration;
use Solspace\Freeform\Library\Integrations\Rules\RulesBasedInterface;
use Solspace\Freeform\Library\Integrations\Rules\RulesTrait;

abstract class ElementIntegration extends BaseIntegration implements ElementIntegrationInterface, RulesBasedInterface
{
    use RulesTrait;

    public function onValidate(Form $form, Element $element): void {}

    public function onBeforeConnect(Form $form, Element $element): void {}

    public function onAfterConnect(Form $form, Element $element): void {}

    protected function getAssignedFormElement(Form $form): ?ElementInterface
    {
        $element = null;
        $elementId = ElementEditBundle::getElementId($form);
        if ($elementId) {
            $element = Elements::getElementById($elementId);
        }

        return $element;
    }

    protected function getMappedValue(string $source, Form $form, ?FieldMapping $mapping = null): mixed
    {
        if (null === $mapping) {
            return null;
        }

        $event = app(FreeformDispatcher::class)->dispatch(new BuildMappingContextEvent($form, $this));
        $mappingContext = $event->getContext();

        foreach ($mapping as $item) {
            if ($source === $item->getSource()) {
                return $item->extractValue($form, $mappingContext);
            }
        }

        return null;
    }

    protected function processMapping(ElementInterface $element, Form $form, ?FieldMapping $mapping = null): void
    {
        if (null === $mapping) {
            return;
        }

        $event = app(FreeformDispatcher::class)->dispatch(new BuildMappingContextEvent($form, $this));
        $mappingContext = $event->getContext();

        $fieldLayout = $element->getFieldLayout();
        if (!$fieldLayout) {
            $fieldLayout = new FieldLayout();
        }

        $customFields = $fieldLayout->getCustomFields();
        $addressMappings = [];
        foreach ($mapping as $item) {
            if (FieldMapItem::TYPE_RELATION === $item->getType() && empty($item->getValue())) {
                continue;
            }

            $craftField = null;
            foreach ($customFields as $field) {
                if ($field->handle === $item->getSource() || null !== AddressFieldMapping::getAttribute($field, $item->getSource())) {
                    $craftField = $field;

                    break;
                }
            }

            $freeformField = null;
            if (FieldMapItem::TYPE_RELATION === $item->getType()) {
                $freeformField = $item->getField($form);
            }

            $key = $item->getSource();
            $value = $item->extractValue($form, $mappingContext);

            $event = new ProcessValueEvent(
                $this,
                $form,
                $craftField,
                $freeformField,
                $key,
                $value
            );

            $event = app(FreeformDispatcher::class)->dispatch($event);
            if (!$event->isValid) {
                continue;
            }

            $addressAttribute = $craftField ? AddressFieldMapping::getAttribute($craftField, $key) : null;
            if (null !== $addressAttribute) {
                $addressMappings[$craftField->handle]['field'] = $craftField;
                $addressMappings[$craftField->handle]['attributes'][$addressAttribute] = $event->getValue();
            } elseif ($craftField) {
                $element->setFieldValue($craftField->handle, $event->getValue());
            } else {
                try {
                    $element->{$key} = $event->getValue();
                } catch (\TypeError) {
                    // Do nothing
                }
            }
        }

        foreach ($addressMappings as $addressMapping) {
            AddressFieldMapping::apply($element, $addressMapping['field'], $addressMapping['attributes']);
        }
    }
}
