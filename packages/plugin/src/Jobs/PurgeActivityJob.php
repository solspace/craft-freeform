<?php

namespace Solspace\Freeform\Jobs;

use Solspace\Freeform\Freeform;

class PurgeActivityJob extends FreeformJob
{
    public const DESCRIPTION = 'Freeform: Purging Activity';

    public ?int $throughId = null;

    public function displayName(): string
    {
        return $this->getDescription();
    }

    public function execute($queue): void
    {
        if (null !== $this->throughId) {
            $service = Freeform::getInstance()->activity;
            $deleted = 0;
            for ($batch = 0; $batch < 20; ++$batch) {
                $count = $service->clearBatch($this->throughId);
                $deleted += $count;
                if ($count < 500) {
                    break;
                }
            }
            if ($deleted) {
                $service->invalidateErrorCount();
            }
            if ($deleted >= 10000) {
                app(FreeformQueueHandler::class)->push(new self(['throughId' => $this->throughId]));
            }

            return;
        }
        $service = Freeform::getInstance()->activity;
        $service->purge();
        if ($service->shouldContinueCleanup()) {
            app(FreeformQueueHandler::class)->push(new self());
        }
    }

    protected function defaultDescription(): string
    {
        return Freeform::t(self::DESCRIPTION);
    }
}
