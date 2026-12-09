<?php

namespace Solspace\Freeform\Bundles\Activity;

use CraftCms\Cms\GarbageCollection\Events\RunningGarbageCollection;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event as SoftEvent;
use Solspace\Freeform\Events\Forms\AfterAsyncSpamValidationEvent;
use Solspace\Freeform\Events\Forms\AfterSavePersistFormEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitAttemptEvent;
use Solspace\Freeform\Events\Forms\AfterValidateEvent;
use Solspace\Freeform\Events\Forms\CreatePersistFormEvent;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpdatePersistFormEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Events\Integrations\FailedRequestEvent;
use Solspace\Freeform\Events\Integrations\IntegrationResponseEvent;
use Solspace\Freeform\Events\Submissions\AfterSubmitEvent;
use Solspace\Freeform\Events\Submissions\SubmitEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\PurgeActivityJob;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Activity\ActivityDiagnostics;
use Solspace\Freeform\Library\Activity\FormChangeSummary;
use Solspace\Freeform\Library\Activity\SpamChecks;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\ActivityService;

class ActivityBundle extends FeatureBundle
{
    private \WeakMap $spamRecorded;
    private \WeakMap $formSnapshots;

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        $this->spamRecorded = new \WeakMap();
        $this->formSnapshots = new \WeakMap();
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(UpdatePersistFormEvent::class, [$this, 'beforeFormSaved'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(CreatePersistFormEvent::class, [$this, 'beforeFormSaved'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSubmitEvent::class, [$this, 'submissionSaved'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterValidateEvent::class, [$this, 'validated'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSubmitAttemptEvent::class, [$this, 'spamChecked'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterAsyncSpamValidationEvent::class, [$this, 'spamChecked'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSavePersistFormEvent::class, [$this, 'formSaved'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(IntegrationResponseEvent::class, [$this, 'integrationResponse'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(FailedRequestEvent::class, [$this, 'integrationFailed'])
        ;
        SoftEvent::listen(JobProcessing::class, function () { $this->service()->reset(); });
        SoftEvent::listen([JobProcessed::class, JobFailed::class], [$this, 'flush']);
        SoftEvent::listen(RequestHandled::class, [$this, 'flush']);
        // Other bundles can log during their own after-request callbacks. Drain any remainder
        // without repeating a successful batch, including normal framework error exits.
        register_shutdown_function([$this, 'flush']);
        SoftEvent::listen(RunningGarbageCollection::class, function () { $this->scheduleCleanup(); });
        if (!app()->runningInConsole()) {
            SoftEvent::listen(RequestHandled::class, [$this, 'scheduleCleanup']);
        }
    }

    // Register the before-save observer ahead of persistence (priority 200+).
    public static function getPriority(): int
    {
        return 100;
    }

    public function beforeFormSaved(PersistFormEvent $event): void
    {
        try {
            if ($this->service()->isEnabled('form-change')) {
                $this->formSnapshots[$event] = FormChangeSummary::capture($event->getFormId());
            }
        } catch (\Throwable) {
            // Comparing a configuration must never affect its save.
        }
    }

    public function flush(): void
    {
        try {
            $this->service()->flush();
        } catch (\Throwable) {
            // Includes component/connection initialization failures at request teardown.
        }
    }

    public function submissionSaved(SubmitEvent $event): void
    {
        if ($event->getSubmission()->isSpam) {
            $this->spamChecked($event);
        } else {
            $this->service()->record('submission', $event->getForm()->getId(), $event->getSubmission()->id);
        }
    }

    public function validated(ValidationEvent $event): void
    {
        $form = $event->getForm();
        if (!$form->isValid() && !$form->isMarkedAsSpam()) {
            $this->service()->recordForForm('validation', $form, ['errorCount' => \count($form->getErrors())]);
        }
    }

    public function spamChecked($event): void
    {
        $form = $event->getForm();
        if (($form->isMarkedAsSpam() || $form->getSubmission()?->isSpam) && !isset($this->spamRecorded[$form])) {
            $this->spamRecorded[$form] = true;
            $this->service()->recordForForm('spam', $form, SpamChecks::metadata($form->getSpamReasons()));
        }
    }

    public function formSaved(PersistFormEvent $event): void
    {
        try {
            if (!$event->hasErrors() && $this->service()->isEnabled('form-change')) {
                $formId = $event->getForm()?->getId() ?? $event->getFormId();
                $metadata = ['summaryIncomplete' => 1];
                if (isset($this->formSnapshots[$event])) {
                    $metadata = FormChangeSummary::compare($this->formSnapshots[$event], FormChangeSummary::capture($formId));
                }
                $this->service()->record('form-change', $formId, null, $metadata);
            }
        } catch (\Throwable) {
            // Activity and its summary are both optional observers of a successful save.
        } finally {
            unset($this->formSnapshots[$event]);
        }
    }

    public function integrationResponse(IntegrationResponseEvent $event): void
    {
        $this->service()->recordIntegrationResponse($event->getResponse()->getStatusCode(), $event->getIntegration()->getId());
    }

    public function integrationFailed(FailedRequestEvent $event): void
    {
        // Connection checks record their own activity when a new failure begins.
        if ($event->isConnectionCheck || $this->service()->hasRecordedIntegrationFailure($event->getException())) {
            return;
        }
        $metadata = ActivityContext::integrationFailure($event->getException()) + ['integrationId' => $event->getIntegration()->getId(), 'attempt' => 1, 'diagnostics' => ActivityDiagnostics::fromException($event->getException())];
        $form = $event->getForm();
        $this->service()->record('integration-error', $form?->getId(), $form?->getSubmission()?->id, $metadata);
    }

    public function scheduleCleanup(): void
    {
        try {
            if (Cache::get('freeform-activity-cleanup')) {
                return;
            }
            if (Cache::add('freeform-activity-cleanup', true, 3600)) {
                try {
                    app(FreeformQueueHandler::class)->push(new PurgeActivityJob());
                } catch (\Throwable) {
                    Cache::forget('freeform-activity-cleanup');
                }
            }
        } catch (\Throwable) {
            // Queue/cache availability must not affect submission requests.
        }
    }

    private function service(): ActivityService
    {
        return Freeform::getInstance()->activity;
    }
}
