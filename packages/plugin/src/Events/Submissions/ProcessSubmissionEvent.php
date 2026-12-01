<?php

namespace Solspace\Freeform\Events\Submissions;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\CancelableArrayableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Jobs\ProcessAiFieldsJob;

class ProcessSubmissionEvent extends CancelableArrayableEvent implements FormEventInterface
{
    private Form $form;

    private Submission $submission;
    private ?ProcessAiFieldsJob $deferredAiFieldsJob = null;
    private ?\Closure $enqueueAiFields = null;

    public function __construct(Form $form, Submission $submission)
    {
        $this->form = $form;
        $this->submission = $submission;

        parent::__construct([]);
    }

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
