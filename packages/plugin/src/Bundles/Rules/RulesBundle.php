<?php

namespace Solspace\Freeform\Bundles\Rules;

use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\PageJumpEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Events\Rules\ProcessPostedRuleValueEvent;
use Solspace\Freeform\Library\Attributes\Attributes;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Serialization\FreeformSerializer;

class RulesBundle extends FeatureBundle
{
    public function __construct(
        private RuleProvider $ruleProvider,
        private RuleValidator $ruleValidator,
        private FreeformSerializer $serializer,
        private ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AttachFormAttributesEvent::class, [$this, 'attachFormAttributes'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderBeforeClosingTagEvent::class, [$this, 'attachRulesJSON'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ValidateEvent::class, [$this, 'validateField'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(PageJumpEvent::class, [$this, 'handleFormPageJump'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(PageJumpEvent::class, [$this, 'handleFormSubmit'])
        ;
    }

    public static function getPriority(): int
    {
        return 50;
    }

    public function attachFormAttributes(AttachFormAttributesEvent $event): void
    {
        $form = $event->getForm();
        $rules = $this->ruleProvider->getFieldRules($form);

        if (empty($rules)) {
            return;
        }

        $form->getAttributes()->set('data-has-rules');
    }

    public function attachRulesJSON(RenderTagEvent $event): void
    {
        $values = [];
        foreach ($event->getForm()->getLayout()->getFields()->getStorableFields() as $field) {
            $processEvent = $this->dispatcher()->dispatch(new ProcessPostedRuleValueEvent($field));

            $values[$field->getHandle()] = $event->getForm()->isPreview() && $this->ruleValidator->isFieldHidden($event->getForm(), $field)
                ? null : $processEvent->getValue();
        }

        $filterRules = static fn ($rule) => $rule->getConditions()->count() > 0;

        $rules = [
            'values' => $values,
            'rules' => [
                'fields' => array_values(array_filter($this->ruleProvider->getFieldRules($event->getForm()), $filterRules)),
                'buttons' => array_values(array_filter($this->ruleProvider->getButtonRules($event->getForm(), true), $filterRules)),
            ],
        ];

        $serialized = $this->serializer->serialize(
            $rules,
            'json',
            ['groups' => 'front-end']
        );

        $attributes = new Attributes(['data-rules-json' => $serialized]);

        $event->addChunk("<div{$attributes}></div>");
    }

    public function validateField(ValidateEvent $event): void
    {
        $form = $event->getForm();
        $field = $event->getField();

        $isHidden = $this->ruleValidator->isFieldHidden($form, $field);
        if (true === $isHidden) {
            $event->isValid = false;
        }
    }

    public function handleFormPageJump(PageJumpEvent $event): void
    {
        $form = $event->getForm();
        $index = $this->ruleValidator->getPageJumpIndex($form);
        if (null === $index) {
            return;
        }

        $event->setJumpToIndex($index);
    }

    public function handleFormSubmit(PageJumpEvent $event): void
    {
        $form = $event->getForm();
        if (!$this->ruleValidator->isFormSubmittable($form)) {
            return;
        }

        $event->setJumpToIndex(-999);
    }

    private function dispatcher(): FreeformDispatcher
    {
        return $this->dispatcher ??= app(FreeformDispatcher::class);
    }
}
