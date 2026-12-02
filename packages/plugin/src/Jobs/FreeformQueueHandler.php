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

use craft\helpers\Queue;
use CraftCms\Cms\Cms;
use CraftCms\Cms\Queue\Contracts\DescribableJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Events\Jobs\QueueJobEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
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
     * Mirrors Craft 6 {@see Queue::push} queue-name / delay / ttr semantics.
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
            ? Cms::config()->lowPriorityQueueName
            : Cms::config()->queueName;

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
        $event = app(FreeformDispatcher::class)->dispatch(
            new QueueJobEvent($job, $priority, $queuedExecution)
        );

        if ($event->shouldQueue()) {
            $this->push($job, $event->getPriority() ?? $this->queuePriority);
        } elseif (method_exists($job, 'handle')) {
            $job->handle();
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
