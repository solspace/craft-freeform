<?php

namespace Solspace\Freeform\Bundles\Form\ElementEdit;

use CraftCms\Cms\Element\Queries\ElementQuery;
use CraftCms\Cms\Field\Data\MultiOptionsFieldData;
use CraftCms\Cms\Field\Data\SingleOptionFieldData;
use CraftCms\Cms\Support\Facades\Elements;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Bundles\Integrations\Elements\AddressFieldMapping;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Fields\Interfaces\BooleanInterface;
use Solspace\Freeform\Fields\Interfaces\MultiValueInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\Types\Elements\ElementIntegration;

class ElementEditBundle extends FeatureBundle
{
    public const ELEMENT_KEY = 'elementId';

    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterContextEvent::class, [$this, 'populateFormWithElementValues'])
        ;
    }

    public static function getPriority(): int
    {
        return 1500;
    }

    public static function getElementId(Form $form)
    {
        return $form->getProperties()->get(self::ELEMENT_KEY);
    }

    public function populateFormWithElementValues(FormEventInterface $event): void
    {
        $form = $event->getForm();
        $elementId = self::getElementId($form);

        if (null === $elementId || !$this->plugin()->isPro()) {
            return;
        }

        $form->disableAjaxReset();

        /** @var ElementIntegration[] $integrations */
        $integrations = $this->integrationsProvider->getForForm($form, Type::TYPE_ELEMENTS);
        $integration = $fieldMapping = $attributeMapping = null;
        foreach ($integrations as $instance) {
            $fieldMapping = $instance->getFieldMapping();
            $attributeMapping = $instance->getAttributeMapping();
            if ($fieldMapping || $attributeMapping) {
                $integration = $instance;

                break;
            }
        }

        if (!$elementId || !$integration) {
            return;
        }

        $element = Elements::getElementById($elementId);
        if (!$element) {
            return;
        }

        if (null !== $attributeMapping) {
            foreach ($attributeMapping as $item) {
                if (FieldMapItem::TYPE_RELATION !== $item->getType()) {
                    continue;
                }

                $value = $element->{$item->getSource()};
                $field = $item->getField($form);
                if (!$field) {
                    continue;
                }

                $item->populateFieldValue($form, $value);
            }
        }

        if (null !== $fieldMapping) {
            $customFields = $element->getFieldLayout()->getCustomFields();
            $addressValues = [];
            foreach ($fieldMapping as $item) {
                if (FieldMapItem::TYPE_RELATION !== $item->getType()) {
                    continue;
                }

                $craftField = null;
                foreach ($customFields as $field) {
                    if ($field->handle === $item->getSource() || null !== AddressFieldMapping::getAttribute($field, $item->getSource())) {
                        $craftField = $field;

                        break;
                    }
                }

                if (!$craftField) {
                    continue;
                }

                $value = $element->getFieldValue($craftField->handle);
                $addressAttribute = AddressFieldMapping::getAttribute($craftField, $item->getSource());
                if (null !== $addressAttribute) {
                    $addresses = $addressValues[$craftField->handle] ??= AddressFieldMapping::getAddresses($element, $craftField);
                    $value = isset($addresses[0]) ? $addresses[0]->{$addressAttribute} : null;
                }
                $field = $item->getField($form);
                if (!$field) {
                    continue;
                }

                if ($value instanceof MultiOptionsFieldData) {
                    $options = $value->getOptions();

                    $values = [];
                    foreach ($options as $option) {
                        if ($option->selected) {
                            $values[] = $option->value;
                        }
                    }

                    if (!$field instanceof MultiValueInterface) {
                        $value = implode(', ', $values);
                    } else {
                        $value = $values;
                    }
                }

                if ($value instanceof ElementQuery) {
                    $value = $value->ids();
                }

                if (!$field instanceof MultiValueInterface && \is_array($value)) {
                    $value = implode(', ', $value);
                }

                if ($field instanceof BooleanInterface) {
                    $field->setChecked($value);
                }

                if ($value instanceof SingleOptionFieldData) {
                    $options = $value->getOptions();

                    foreach ($options as $option) {
                        if ($option->selected) {
                            $value = $option->value;
                        }
                    }
                }

                $item->populateFieldValue($form, $value);
            }
        }
    }
}
