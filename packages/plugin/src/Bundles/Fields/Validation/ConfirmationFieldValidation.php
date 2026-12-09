<?php

namespace Solspace\Freeform\Bundles\Fields\Validation;

use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Events\Submissions\BeforeSubmitEvent;
use Solspace\Freeform\Fields\Implementations\Pro\ConfirmationField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\NoStorageInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class ConfirmationFieldValidation extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ValidateEvent::class, [$this, 'validate'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeSubmitEvent::class, [$this, 'beforeSubmit'])
        ;
    }

    public function validate(ValidateEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof ConfirmationField) {
            return;
        }

        $form = $event->getForm();

        $parent = $field->getParentField();
        $targetFieldUid = $field->getTargetField()?->getUid();
        if (!$targetFieldUid) {
            if ($parent instanceof RepeaterField) {
                $field->addError(Freeform::t('The confirmation target is unavailable in this item.'));
            }

            return;
        }

        $targetField = $parent instanceof RepeaterField ? $parent->getConfirmationTarget($field) : $form->get($targetFieldUid);
        if (!$targetField) {
            if ($parent instanceof RepeaterField) {
                $field->addError(Freeform::t('The confirmation target is unavailable in this item.'));
            }

            return;
        }

        $targetValue = $targetField->getValue();
        if ($targetValue !== $field->getValue()) {
            $field->addError(
                Freeform::t(
                    'This value must match the value for {targetFieldLabel}',
                    ['targetFieldLabel' => $targetField->getLabel()],
                )
            );
        }
    }

    public function beforeSubmit(BeforeSubmitEvent $event): void
    {
        $form = $event->getForm();

        /** @var ConfirmationField[] $confirmFields */
        $confirmFields = $form->getFields()->getList(ConfirmationField::class);
        if (!$confirmFields->count()) {
            return;
        }

        $submission = $event->getSubmission();

        foreach ($confirmFields as $field) {
            if (!$field->getTargetField() instanceof NoStorageInterface) {
                continue;
            }

            $submission->{$field->getHandle()}->setValue(null);
        }
    }
}
