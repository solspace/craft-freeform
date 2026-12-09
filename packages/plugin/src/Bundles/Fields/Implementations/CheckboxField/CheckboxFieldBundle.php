<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\CheckboxField;

use Solspace\Freeform\Events\Fields\TransformFromPostEvent;
use Solspace\Freeform\Events\Fields\TransformFromStorageEvent;
use Solspace\Freeform\Events\Fields\TransformValueEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Rules\ProcessPostedRuleValueEvent;
use Solspace\Freeform\Events\Submissions\RenderTableValueEvent;
use Solspace\Freeform\Events\Submissions\SetSubmissionFieldValueEvent;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class CheckboxFieldBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterContextEvent::class, [$this, 'handleCheckedByDefault'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeHandleRequestEvent::class, [$this, 'handleCheckedByDefault'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(TransformFromPostEvent::class, [$this, 'handleTransform'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(TransformFromStorageEvent::class, [$this, 'handleTransform'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SetSubmissionFieldValueEvent::class, [$this, 'processInitialCheckedState'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderTableValueEvent::class, [$this, 'renderTableValue'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessPostedRuleValueEvent::class, [$this, 'processPostedRuleValue'])
        ;
    }

    public function handleCheckedByDefault(FormEventInterface $event): void
    {
        $form = $event->getForm();
        if ($form->isGraphQLPosted()) {
            return;
        }

        /** @var CheckboxField[] $fields */
        $fields = $form->getLayout()->getFields(CheckboxField::class);
        foreach ($fields as $field) {
            if (null === $field->isChecked()) {
                $field->setChecked($field->isCheckedByDefault());
            }
        }
    }

    public function handleTransform(TransformValueEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof CheckboxField) {
            return;
        }

        if ($event->getValue()) {
            $field->setChecked(true);
            $event->setValue($field->getDefaultValue());
        } else {
            $field->setChecked(false);
            $event->setValue('');
        }
    }

    public function processPostedRuleValue(ProcessPostedRuleValueEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof CheckboxField) {
            return;
        }

        $event->setValue($field->isChecked() ? '1' : '');
    }

    public function processInitialCheckedState(SetSubmissionFieldValueEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof CheckboxField) {
            return;
        }

        $value = $event->getValue();
        $field->setChecked((bool) $value);
    }

    public function renderTableValue(RenderTableValueEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof CheckboxField) {
            return;
        }

        $event->setOutput($field->getValue() ?: '-');
    }
}
