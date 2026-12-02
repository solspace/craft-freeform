<?php

namespace Solspace\Freeform\Bundles\Digest;

use Carbon\Carbon;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event as SoftEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\SendDigestJob;
use Solspace\Freeform\Library\Bundles\FeatureBundle;

class DigestBundle extends FeatureBundle
{
    public const CACHE_KEY_DIGEST = 'freeform-digest-bundle-queued';

    public const CACHE_TTL_DIGEST = 60 * 60; // every 1h

    public function __construct()
    {
        if (!$this->plugin()->isInstalled || app()->runningInConsole()) {
            return;
        }

        // Craft 6 implementation mirroring Application::EVENT_AFTER_REQUEST — queue before terminate.
        SoftEvent::listen(RequestHandled::class, [$this, 'triggerDigest']);
    }

    public function triggerDigest(): void
    {
        $settings = $this->plugin()->settings;

        $devRecipients = $settings->getDigestRecipients();
        $clientRecipients = $settings->getClientDigestRecipients();

        if (!$devRecipients->count() && !$clientRecipients->count()) {
            return;
        }

        if (Freeform::isLocked(self::CACHE_KEY_DIGEST, self::CACHE_TTL_DIGEST)) {
            return;
        }

        $job = new SendDigestJob(new Carbon('now'));
        app(FreeformQueueHandler::class)->push($job, $settings->getQueuePriority());
    }
}
