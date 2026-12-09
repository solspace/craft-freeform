<?php

namespace Solspace\Freeform\Bundles\WelcomeScreen;

use CraftCms\Cms\Plugin\Events\PluginInstalled;
use CraftCms\Cms\Support\Url;
use Illuminate\Support\Facades\Event;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;

class WelcomeScreenBundle extends FeatureBundle
{
    public function __construct()
    {
        Event::listen(PluginInstalled::class, [$this, 'redirectToWelcome']);
    }

    public function redirectToWelcome(PluginInstalled $event): void
    {
        if (!$event->plugin instanceof Freeform) {
            return;
        }

        if (request()->isCpRequest()) {
            redirect(Url::cpUrl('freeform/welcome'))->send();
        }
    }
}
