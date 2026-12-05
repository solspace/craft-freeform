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

use craft\db\Query;
use craft\db\Table;
use craft\helpers\Queue;
use craft\queue\JobInterface;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Jobs\QueueJobEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Mailing\RetryableNotificationPreparationException;
use Solspace\Freeform\Services\SettingsService;
use yii\base\Event;

class FreeformQueueHandler
{
    public const EVENT_BEFORE_QUEUE_JOB = 'before-queue-job';

    private ?int $queuePriority;

    public function __construct(
        private SettingsService $settingsService
    ) {
        $this->queuePriority = $this->settingsService->getQueuePriority();
    }

    public function queueSingleJobInstance(JobInterface $job): void
    {
        if ($this->isJobInQueue($job)) {
            return;
        }

        Queue::push($job, $this->queuePriority);
    }

    public function queueJob(JobInterface $job, ?int $priority = null, bool $queuedExecution = true): void
    {
        $event = $this->prepareJob($job, $priority, $queuedExecution);

        $queue = \Craft::$app->getQueue();

        if ($event->shouldQueue()) {
            Queue::push($job, $event->getPriority() ?? $this->queuePriority);
        } else {
            try {
                $job->execute($queue);
            } catch (RetryableNotificationPreparationException) {
                // Inline notifications have already recorded this failure.
            }
        }
    }

    public function executeNotificationJob(NotificationJobInterface $job, ?int $priority = null): void
    {
        $this->queueJob($job, $priority, $this->settingsService->isNotificationQueueEnabled());
    }

    public function executeIntegrationJob(IntegrationJobInterface $job, ?int $priority = null): void
    {
        $this->queueJob($job, $priority, $this->settingsService->isIntegrationQueueEnabled());
    }

    public function executeAiFieldsJob(AiFieldsJobInterface $job, ?int $priority = null): void
    {
        $this->queueJob($job, $priority, $this->settingsService->isAiFieldQueueEnabled());
    }

    public function executeOrDeferAiFieldsJob(ProcessAiFieldsJob $job, Form $form, Submission $submission, int $priority): ?\Closure
    {
        $event = $this->prepareJob($job, $priority, $this->settingsService->isAiFieldQueueEnabled() && (bool) $submission->id);

        if (!$submission->id || !$event->shouldQueue()) {
            $job->executeForSubmission($form, $submission);

            return null;
        }

        return fn () => Queue::push($job, $event->getPriority() ?? $this->queuePriority);
    }

    private function prepareJob(JobInterface $job, ?int $priority, bool $queuedExecution): QueueJobEvent
    {
        $event = new QueueJobEvent($job, $priority, $queuedExecution);
        Event::trigger($this, self::EVENT_BEFORE_QUEUE_JOB, $event);

        return $event;
    }

    private function isJobInQueue(JobInterface $job): bool
    {
        $description = $job->getDescription();

        return (new Query())
            ->from(Table::QUEUE)
            ->where([
                'description' => $description,
                'fail' => false,
            ])
            ->andWhere(['dateReserved' => null])
            ->exists()
        ;
    }
}
