<?php

namespace Solspace\Freeform\Bundles\Form\SpamControl;

use CraftCms\Cms\Support\Facades\ElementCaches;
use Solspace\Freeform\Elements\SpamSubmission;
use Solspace\Freeform\Events\Forms\AfterHandleRequestEvent;
use Solspace\Freeform\Events\Forms\AfterValidateEvent;
use Solspace\Freeform\Events\Forms\BeforeResetEvent;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Events\Forms\ResetEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Events\Submissions\AfterSubmitEvent;
use Solspace\Freeform\Events\Submissions\SubmitEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Eloquent\SpamReasonRepository;
use Solspace\Freeform\Records\SpamReasonRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SettingsService;

class SpamControl extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterHandleRequestEvent::class, [$this, 'redirectPage'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterValidateEvent::class, [$this, 'handleValidation'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeResetEvent::class, [$this, 'handleFormReset'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSubmitEvent::class, [$this, 'persistSpamReasons'])
        ;
    }

    public function redirectPage(HandleRequestEvent $event): void
    {
        $spamReasons = $this->getSpamReasons($event->getForm());
        if ($spamReasons && $this->getSettingsService()->isSpamBehaviorReloadForm()) {
            redirect($event->getRequest()->fullUrl())->send();
        }
    }

    public function handleValidation(ValidationEvent $event): void
    {
        $form = $event->getForm();
        if ($form->isMarkedAsSpam()) {
            if (!$form->isValid()) {
                return;
            }

            if ($form->isLastPage()) {
                $this->getFormsService()->incrementSpamBlockCount($form);
            }
        }
    }

    public function persistSpamReasons(SubmitEvent $event): void
    {
        $form = $event->getForm();
        $submission = $event->getSubmission();

        if (!$submission->isSpam || !$form->isMarkedAsSpam()) {
            return;
        }

        $spamReasons = $form->getSpamReasons();
        $eloquent = SpamReasonRepository::isAvailable() ? new SpamReasonRepository() : null;
        foreach ($spamReasons as $reason) {
            $record = new SpamReasonRecord();
            $record->submissionId = $submission->getId();
            $record->reasonType = $reason['type'];
            $record->reasonMessage = $reason['message'];
            $record->reasonValue = $reason['value'];
            if ($eloquent) {
                $row = $eloquent->createRow([
                    'submissionId' => (int) $record->submissionId,
                    'reasonType' => $record->reasonType,
                    'reasonMessage' => $record->reasonMessage,
                    'reasonValue' => $record->reasonValue,
                ]);
                SpamReasonRecord::hydrateFromRow($record, $row);
            } else {
                $record->save();
            }
        }

        // Craft saves these as Submission elements, but the Spam index queries SpamSubmission.
        ElementCaches::invalidateForElementType(SpamSubmission::class);
    }

    public function handleFormReset(ResetEvent $event): void
    {
        $event->getForm()->getProperties()->set(Form::PROPERTY_SPAM_REASONS, []);
    }

    private function getSpamReasons(Form $form): array
    {
        $bag = $form->getProperties();

        return $bag->get(Form::PROPERTY_SPAM_REASONS, []);
    }

    private function getFormsService(): FormsService
    {
        return Freeform::getInstance()->forms;
    }

    private function getSettingsService(): SettingsService
    {
        return Freeform::getInstance()->settings;
    }
}
