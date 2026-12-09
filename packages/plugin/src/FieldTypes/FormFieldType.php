<?php

namespace Solspace\Freeform\FieldTypes;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Field\Field;
use CraftCms\Cms\Gql\Gql as GqlService;
use CraftCms\Cms\Gql\GqlHelper;
use CraftCms\Cms\Support\Query;
use GraphQL\Type\Definition\Type;
use Solspace\Freeform\Bundles\GraphQL\Arguments\FormArguments;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\FormInterface;
use Solspace\Freeform\Bundles\GraphQL\Resolvers\FormResolver;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\Cp;
use Solspace\Freeform\Library\Helpers\SitesHelper;

use function CraftCms\Cms\template;

class FormFieldType extends Field
{
    public array|string $forms = '*';

    public static function displayName(): string
    {
        return Freeform::t('Freeform Form');
    }

    public static function defaultSelectionLabel(): string
    {
        return Freeform::t('Add a form');
    }

    public static function icon(): string
    {
        return Freeform::getInstance()->getControlPanelIcon();
    }

    // Craft 4
    public function getContentColumnType(): string
    {
        // Map column type via Craft 6 Query::TYPE_INTEGER.
        return Query::TYPE_INTEGER;
    }

    // Craft 5
    public static function dbType(): array|string|null
    {
        return Query::TYPE_INTEGER;
    }

    public function getInputHtml(mixed $value, ?ElementInterface $element = null): string
    {
        $freeform = Freeform::getInstance();

        $site = SitesHelper::getCurrentCpPageSiteHandle();
        $forms = $freeform->forms->getAllForms(true, $site);

        if ($freeform->settings->isFormFieldShowOnlyAllowedForms()) {
            $allowedIds = $freeform->forms->getAllowedFormIds();
        } else {
            $allowedIds = $freeform->forms->getAllFormIds();
        }

        if ('*' !== $this->forms && \is_array($this->forms)) {
            $allowedIds = array_intersect($this->forms, $allowedIds);
        }

        $formOptions = ['' => Freeform::t('Select a form')];

        foreach ($forms as $form) {
            if (!\is_array($form) && !$form instanceof Form) {
                continue;
            }

            if (\in_array($form->getId(), $allowedIds)) {
                $formOptions[(int) $form->getId()] = $form->getName();
            }
        }

        return template('freeform/_components/fieldTypes/form', [
            'name' => $this->handle,
            'forms' => $forms,
            'formOptions' => $formOptions,
            'selectedForm' => $value instanceof Form ? $value->getId() : null,
        ]);
    }

    public function serializeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        if ($value instanceof Form) {
            return $value->getId();
        }

        return parent::serializeValue($value, $element);
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        if ($value instanceof Form) {
            return $value;
        }

        return Freeform::getInstance()->forms->getFormById((int) $value);
    }

    public function getContentGqlType(): array|Type
    {
        $gqlType = [
            'name' => $this->handle,
            'type' => FormInterface::getType(),
            'args' => FormArguments::getArguments(),
            'resolve' => FormResolver::class.'::resolveOne',
        ];

        $gqlType['complexity'] = GqlHelper::relatedArgumentComplexity(GqlService::GRAPHQL_COMPLEXITY_EAGER_LOAD);

        return $gqlType;
    }

    public function getSettingsHtml(): ?string
    {
        $forms = Freeform::getInstance()->forms->getAllFormNames();

        return Cp::checkboxSelectFieldHtml([
            'label' => Freeform::t('Available Forms'),
            'instructions' => Freeform::t('Select which forms should be available for selection.'),
            'name' => 'forms',
            'showAllOption' => true,
            'values' => $this->forms,
            'errors' => $this->getErrors('forms'),
            'options' => array_map(
                static fn ($name, $id) => ['label' => $name, 'value' => $id],
                $forms,
                array_keys($forms)
            ),
        ]);
    }

    protected function optionsSettingLabel(): string
    {
        return Freeform::t('Freeform Options');
    }
}
