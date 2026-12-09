<?php

namespace Solspace\Freeform\Bundles\Form\Context\Request;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\BeforeResetEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Forms\ResetEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class EditSubmissionContext
{
    public const TOKEN_KEY = 'submissionToken';

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeHandleRequestEvent::class, [$this, 'applySubmissionToForm'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterContextEvent::class, [$this, 'applySubmissionToForm'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeResetEvent::class, [$this, 'skipResetOnEdit'])
        ;
    }

    public static function getToken(Form $form)
    {
        return $form->getProperties()->get(self::TOKEN_KEY);
    }

    public function skipResetOnEdit(ResetEvent $event): void
    {
        if (!$event->isValid) {
            return;
        }

        $token = self::getToken($event->getForm());
        if ($token) {
            $event->isValid = false;
        }
    }

    public function applySubmissionToForm(FormEventInterface $event): void
    {
        $form = $event->getForm();
        $token = self::getToken($event->getForm());
        if (!$token) {
            return;
        }

        $submission = Freeform::getInstance()->submissions->getSubmissionByToken($token);
        if (!$submission instanceof Submission || (int) $submission->formId !== $form->getId()) {
            return;
        }

        $form->setSubmission($submission);

        $form->disableAjaxReset();
        foreach ($form->getLayout()->getFields()->getStorableFields() as $field) {
            if (isset($submission->{$field->getHandle()})) {
                $submissionValue = $submission->{$field->getHandle()};
                if ($submissionValue instanceof FieldInterface) {
                    $value = $submissionValue->getValue();
                } else {
                    $value = $submissionValue;
                }

                if ($field instanceof CheckboxField) {
                    $field->setChecked((bool) $value);
                }

                $field->setValue($value);
            }
        }
    }
}
