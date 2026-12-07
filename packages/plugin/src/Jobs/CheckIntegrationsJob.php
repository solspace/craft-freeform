<?php

namespace Solspace\Freeform\Jobs;

use craft\queue\BaseJob;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\Integrations\ScheduledConnectionChecks;
use yii\queue\RetryableJobInterface;

class CheckIntegrationsJob extends BaseJob implements RetryableJobInterface
{
    public string $token;

    public function execute($queue): void
    {
        \Craft::$container->get(ScheduledConnectionChecks::class)->checkBatch($this->token);
    }

    public function getTtr(): int
    {
        // Some SDK-based probes use longer timeouts than the shared HTTP client.
        return 600;
    }

    public function canRetry($attempt, $error): bool
    {
        return false;
    }

    protected function defaultDescription(): ?string
    {
        return Freeform::t('Freeform: Checking integration connections');
    }
}
