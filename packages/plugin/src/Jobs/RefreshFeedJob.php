<?php

namespace Solspace\Freeform\Jobs;

/** Allow feed refresh jobs queued before the v6 upgrade to finish harmlessly. */
class RefreshFeedJob extends FreeformJob
{
    public function __construct(public string $token = '')
    {
        parent::__construct();
    }

    public function execute($queue): void {}
}
