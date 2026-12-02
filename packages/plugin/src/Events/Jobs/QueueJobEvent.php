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

namespace Solspace\Freeform\Events\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}
 * before a job is queued, so listeners can change its priority or bypass the queue.
 *
 * Replaces the legacy `FreeformQueueHandler::EVENT_BEFORE_QUEUE_JOB` Yii event.
 */
class QueueJobEvent extends CancelableEvent
{
    private bool $bypassQueue = false;

    public function __construct(
        private ShouldQueue $job,
        private ?int $priority = null,
        private bool $queuedExecution = true
    ) {}

    public function fields(): array
    {
        return ['isValid', 'job', 'priority', 'queuedExecution', 'bypassQueue'];
    }

    public function getJob(): ShouldQueue
    {
        return $this->job;
    }

    public function getPriority(): ?int
    {
        return $this->priority;
    }

    public function setPriority(?int $priority): void
    {
        $this->priority = $priority;
    }

    public function shouldQueue(): bool
    {
        return $this->queuedExecution && !$this->bypassQueue;
    }

    public function setQueuedExecution(bool $queuedExecution): void
    {
        $this->queuedExecution = $queuedExecution;
    }

    public function bypassQueue(): void
    {
        $this->bypassQueue = true;
    }

    public function isBypassQueue(): bool
    {
        return $this->bypassQueue;
    }
}
