<?php

namespace Solspace\Freeform\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Solspace\Freeform\Events\Integrations\ProcessPostedValuesEvent;

/**
 * Marker for Freeform form-scoped queue jobs (no Yii JobInterface).
 */
interface FormJobInterface extends ShouldQueue
{
    /**
     * @deprecated 6.0.0 Listen for {@see ProcessPostedValuesEvent} via FreeformDispatcher
     */
    public const EVENT_PROCESS_POSTED_DATA = 'process-posted-data';
}
