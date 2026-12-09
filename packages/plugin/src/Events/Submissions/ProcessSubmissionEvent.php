<?php

namespace Solspace\Freeform\Events\Submissions;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Jobs\ProcessAiFieldsJob;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class ProcessSubmissionEvent extends CancelableEvent implements FormEventInterface
{
    private ?ProcessAiFieldsJob $deferredAiFieldsJob = null;
    private ?\Closure $enqueueAiFields = null;

    public function __construct(
        private Form $form,
        private Submission $submission,
    ) {}

    public function fields(): array
    {
        return ['form', 'submission'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getSubmission(): Submission
    {
        return $this->submission;
    }

    public function deferAiFieldsJob(ProcessAiFieldsJob $job, \Closure $enqueue): void
    {
        $this->deferredAiFieldsJob = $job;
        $this->enqueueAiFields = $enqueue;
    }

    public function getDeferredAiFieldsJob(): ?ProcessAiFieldsJob
    {
        return $this->deferredAiFieldsJob;
    }

    public function enqueueDeferredAiFields(): void
    {
        $enqueue = $this->enqueueAiFields;
        $this->enqueueAiFields = null;
        $this->deferredAiFieldsJob = null;
        $enqueue?->__invoke();
    }
}
