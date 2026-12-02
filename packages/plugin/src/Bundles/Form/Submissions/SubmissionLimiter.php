<?php

namespace Solspace\Freeform\Bundles\Form\Submissions;

use Carbon\Carbon;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Bundles\Form\Limiting\SubmissionLimit;
use Solspace\Freeform\Events\Forms\AfterSubmitAttemptEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class SubmissionLimiter extends FeatureBundle
{
    public const BAG_KEY = 'submissionLimit';

    /** @var array<int, Lock> */
    private array $locks = [];

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SubmitEvent::class, [$this, 'handleLimit'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSubmitAttemptEvent::class, [$this, 'releaseLock'])
        ;
    }

    public static function getPriority(): int
    {
        // Resolve restored/template properties and run after spam/duplicate checks.
        return 1200;
    }

    public function handleLimit(SubmitEvent $event): void
    {
        $form = $event->getForm();
        $config = SubmissionLimit::resolve($form);
        if (null === $config || !$event->isValid || $form->getActions() || $form->getSubmission()?->id) {
            return;
        }

        if (SubmissionLimit::isBuilderEnabled($form) && (!$form->getSettings()->getGeneral()->storeData || !$form->hasOptInPermission())) {
            $form->addError(Freeform::t('Submission limits require stored submissions.'));
            $event->isValid = false;

            return;
        }

        $key = 'freeform-submission-limit-'.$form->getId();
        $lock = Cache::lock($key, 10);
        if (!$lock->get()) {
            $form->addError(Freeform::t('Another submission is being processed. Please try again.'));
            $event->isValid = false;

            return;
        }

        $this->locks[spl_object_id($form)] = $lock;

        try {
            // Recheck while holding the form lock until persistence finishes, so
            // simultaneous requests cannot take the last slot.
            $submission = $event->getSubmission();
            $submission->dateCreated ??= Carbon::now('UTC');
            $count = SubmissionLimit::getCount($form, $submission->dateCreated);
            if ($count >= $config['limit']) {
                $form->addError($form->getSubmissionLimitMessage() ?: Freeform::t('Submission limit reached'));
                $event->isValid = false;
                $this->releaseLock($event);
            }
        } catch (\Throwable $exception) {
            $this->releaseLock($event);

            throw $exception;
        }
    }

    public function releaseLock(SubmitEvent $event): void
    {
        $id = spl_object_id($event->getForm());
        if (isset($this->locks[$id])) {
            $this->locks[$id]->release();
            unset($this->locks[$id]);
        }
    }
}
