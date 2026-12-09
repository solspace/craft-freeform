<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Jobs;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Queue\Contracts\DescribableJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Jobs\QueueJobEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Mailing\RetryableNotificationPreparationException;
use Solspace\Freeform\Services\SettingsService;

/**
 * Prefer {@see FreeformJob} (ShouldQueue) for Freeform jobs.
 * {@see ShouldQueue} jobs dispatch via Laravel {@see dispatch()} (Craft 6 core).
 * Sync path calls {@see handle()} (no Yii queue execute).
 * Dedup ({@see isJobInQueue}) still reads the legacy Yii `queue` table — replace when
 *   job-progress store is the only writer.
 */
class FreeformQueueHandler
{
    /**
     * @deprecated 6.0.0 Listen for {@see QueueJobEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_QUEUE_JOB = 'before-queue-job';

    private ?int $queuePriority;

    public function __construct(
        private SettingsService $settingsService
    ) {
        $this->queuePriority = $this->settingsService->getQueuePriority();
    }

    /**
     * Push: Laravel {@see dispatch()} for {@see ShouldQueue}.
     *
     * Mirrors Craft Queue::push queue-name / delay / ttr semantics.
     */
    public function push(
        ShouldQueue $job,
        ?int $priority = null,
        ?int $delay = null,
        ?int $ttr = null,
    ): void {
        $priority ??= $this->queuePriority;

        if (null !== $ttr && property_exists($job, 'timeout')) {
            $job->timeout = $ttr;
        }

        $queueName = $priority > 1024
            ? Cms::config()->queue->lowPriorityName
            : Cms::config()->queue->name;

        $pending = dispatch($job)->onQueue($queueName);
        if (null !== $delay && $delay > 0) {
            $pending->delay($delay);
        }
    }

    public function queueSingleJobInstance(ShouldQueue $job): void
    {
        if (!$this->supportsLegacyQueueTable()) {
            return;
        }

        if ($job instanceof DescribableJob && $this->isJobInQueue($job)) {
            return;
        }

        $this->push($job, $this->queuePriority);
    }

    public function queueJob(ShouldQueue $job, ?int $priority = null, bool $queuedExecution = true): void
    {
        $event = $this->prepareJob($job, $priority, $queuedExecution);

        if ($event->shouldQueue()) {
            $this->push($job, $event->getPriority() ?? $this->queuePriority);
        } elseif (method_exists($job, 'handle')) {
            try {
                $job->handle();
            } catch (RetryableNotificationPreparationException) {
                // Inline notifications have already recorded this failure.
            }
        }
    }

    public function executeNotificationJob(NotificationJobInterface $job, ?int $priority = null): void
    {
        $this->queueJob($job, $priority, $this->settingsService->isQueueEnabled());
    }

    public function executeIntegrationJob(IntegrationJobInterface $job, ?int $priority = null): void
    {
        $this->queueJob($job, $priority, $this->settingsService->isQueueEnabled());
    }

    public function executeAiFieldsJob(AiFieldsJobInterface $job, ?int $priority = null): void
    {
        $this->queueJob($job, $priority, $this->settingsService->isQueueEnabled());
    }

    public function executeOrDeferAiFieldsJob(ProcessAiFieldsJob $job, Form $form, Submission $submission, int $priority): ?\Closure
    {
        $event = $this->prepareJob($job, $priority, $this->settingsService->isQueueEnabled() && (bool) $submission->id);

        if (!$submission->id || !$event->shouldQueue()) {
            $job->executeForSubmission($form, $submission);

            return null;
        }

        return fn () => $this->push($job, $event->getPriority() ?? $this->queuePriority);
    }

    private function prepareJob(ShouldQueue $job, ?int $priority, bool $queuedExecution): QueueJobEvent
    {
        return app(FreeformDispatcher::class)->dispatch(new QueueJobEvent($job, $priority, $queuedExecution));
    }

    private function isJobInQueue(DescribableJob $job): bool
    {
        if (!$this->supportsLegacyQueueTable()) {
            return false;
        }

        foreach (['description', 'fail', 'dateReserved'] as $column) {
            if (!Schema::hasColumn('queue', $column)) {
                return false;
            }
        }

        return DB::table('queue')
            ->where('description', $job->getDescription())
            ->where('fail', false)
            ->whereNull('dateReserved')
            ->exists()
        ;
    }

    private function supportsLegacyQueueTable(): bool
    {
        return Schema::hasTable('queue');
    }
}
