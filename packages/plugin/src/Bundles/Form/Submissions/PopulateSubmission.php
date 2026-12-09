<?php

namespace Solspace\Freeform\Bundles\Form\Submissions;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\AfterHandleRequestEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class PopulateSubmission extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterHandleRequestEvent::class, [$this, 'populateSubmissionValues'])
        ;
    }

    public static function getPriority(): int
    {
        return 1;
    }

    public function populateSubmissionValues(FormEventInterface $event): void
    {
        $form = $event->getForm();
        $submission = $form->getSubmission();
        $generalSettings = $form->getSettings()->getGeneral();

        if (!$submission) {
            return;
        }

        $fields = $form->getLayout()->getFields()->getStorableFields();

        $data = [];
        foreach ($fields as $field) {
            if (!$form->hasFieldBeenSubmitted($field)) {
                continue;
            }

            if ($field instanceof FileUploadField && $submission->id && empty($field->getValue())) {
                continue;
            }

            $data[$field->getHandle()] = $field->getValue();
        }

        $submission->setFormFieldValues($data, false);

        $dateCreated = new \DateTime();
        if (!$submission->id) {
            $collectIps = $generalSettings->collectIpAddresses;

            $submission->ip = $collectIps ? request()->ip() : null;
            $submission->formId = $form->getId();
            $submission->isSpam = $form->isMarkedAsSpam();
            $submission->dateCreated = $dateCreated;
            $submission->statusId = $generalSettings->defaultStatus;
        }

        $submission->title = Submission::generateTitle($submission, $form);
    }
}
