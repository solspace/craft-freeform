<?php

namespace Solspace\Freeform\FieldTypes;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Field\Field;
use CraftCms\Cms\Field\FieldContext;
use CraftCms\Cms\Gql\Gql as GqlService;
use CraftCms\Cms\Gql\GqlHelper;
use CraftCms\Cms\Support\Query;
use CraftCms\Cms\Ui\Contracts\Control;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Nodes\Field as UiField;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use GraphQL\Type\Definition\Type;
use Solspace\Freeform\Bundles\GraphQL\Arguments\FormArguments;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\FormInterface;
use Solspace\Freeform\Bundles\GraphQL\Resolvers\FormResolver;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\SitesHelper;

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
        return 'file-pen';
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

    public function uiControl(FieldContext $context): Control
    {
        $freeform = Freeform::getInstance();

        $site = SitesHelper::getCurrentCpPageSiteHandle();
        $forms = $freeform->forms->getAllForms(true, $site);

        if ($freeform->settings->isFormFieldShowOnlyAllowedForms()) {
            $allowedIds = $freeform->forms->getAllowedFormIds();
        } else {
            $allowedIds = $freeform->forms->getAllFormIds();
        }

        if (\is_array($this->forms) && !\in_array('*', $this->forms, true)) {
            $allowedIds = array_intersect($this->forms, $allowedIds);
        }

        $options = [];
        foreach ($forms as $form) {
            if (\in_array($form->getId(), $allowedIds)) {
                $options[] = ['value' => (string) $form->getId(), 'label' => $form->getName()];
            }
        }

        return Choice::make($context->path)
            ->options($options)
            ->placeholder(Freeform::t('Select a form'))
            ->value($context->value instanceof Form ? (string) $context->value->getId() : null)
        ;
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

    public function settingsUi(UiContext $context = new UiContext()): Ui
    {
        $options = [];
        foreach (Freeform::getInstance()->forms->getAllFormNames() as $id => $name) {
            $options[] = ['value' => (string) $id, 'label' => $name];
        }

        return Ui::make([
            UiField::make(Freeform::t('Available Forms'))
                ->instructions(Freeform::t('Select which forms should be available for selection.'))
                ->control(Choice::make('forms')
                    ->multiple()
                    ->options($options)
                    ->allOption(value: '*')
                    ->value(array_map('strval', (array) $this->forms))),
        ]);
    }
}
