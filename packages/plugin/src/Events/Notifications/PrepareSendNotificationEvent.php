<?php

namespace Solspace\Freeform\Events\Notifications;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}
 * when a {@see SendNotificationsJob} is created, so listeners can adjust the job.
 *
 * Replaces the legacy `SendNotificationsJob::EVENT_PREPARE_NOTIFICATION_JOB` Yii event.
 */
class PrepareSendNotificationEvent extends CancelableEvent
{
    public function __construct(private SendNotificationsJob $job) {}

    public function fields(): array
    {
        return ['isValid', 'job'];
    }

    public function getJob(): SendNotificationsJob
    {
        return $this->job;
    }
}
