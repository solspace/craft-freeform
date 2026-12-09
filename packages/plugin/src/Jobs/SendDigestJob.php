<?php

namespace Solspace\Freeform\Jobs;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Solspace\Freeform\Freeform;

class SendDigestJob extends FreeformJob
{
    public $unique = true;

    public function __construct(public Carbon $refDate)
    {
        parent::__construct();
        $this->timeout = 300;
    }

    public function execute($queue): void
    {
        try {
            $freeform = Freeform::getInstance();

            $freeform->digest->triggerDigest($this->refDate);
        } catch (\Throwable $exception) {
            Log::error('SendDigestJob execute - Failed: '.$exception->getMessage(), ['category' => __METHOD__]);

            throw $exception;
        }
    }

    public function canRetry($attempt, $error): bool
    {
        return false;
    }

    public function getUniqueId(): string
    {
        return 'send-digest-job-'.$this->refDate->format('Y-m-d');
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Sending Digest Email');
    }
}
