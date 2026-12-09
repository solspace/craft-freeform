<?php

namespace Solspace\Freeform\Services\Form;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\CreateSubmissionEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\BaseService;

class SubmitService extends BaseService
{
    public function submit(Form $form, $data): void
    {
        $generalSettings = $form->getSettings()->getGeneral();
        if (!$generalSettings->storeData) {
            Freeform::getInstance()
                ->logger
                ->getLogger('freeform')
                ->warning(
                    'Form submission was not stored because the "Store Data" setting is disabled.',
                    [
                        'context' => 'Manual Form submit API',
                        'form' => [
                            'id' => $form->getId(),
                            'handle' => $form->getHandle(),
                        ],
                    ]
                )
            ;

            return;
        }

        $submission = Submission::create($form);

        $event = app(FreeformDispatcher::class)->dispatch(new CreateSubmissionEvent($form, $submission));

        $form->setSubmission($event->getSubmission());
        $form->disableFunctionality([
            'honeypot',
            'javascriptTest',
            'captchas',
        ]);

        $submission = $event->getSubmission();
        $submission->setFormFieldValues($data, false);
        $form->setFieldValues($data);

        $dateCreated = new \DateTime();
        $collectIps = $generalSettings->collectIpAddresses;

        $submission->ip = $collectIps ? request()->ip() : null;
        $submission->formId = $form->getId();
        $submission->dateCreated = $dateCreated;
        $submission->statusId = $generalSettings->defaultStatus;
        $submission->title = Submission::generateTitle($submission, $form);

        Freeform::getInstance()->submissions->handleSubmission($form);
    }
}
