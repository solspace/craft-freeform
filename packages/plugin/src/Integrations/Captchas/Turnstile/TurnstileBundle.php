<?php

namespace Solspace\Freeform\Integrations\Captchas\Turnstile;

use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class TurnstileBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(CollectScriptsEvent::class, [$this, 'collectScripts'])
        ;
    }

    public function collectScripts(CollectScriptsEvent $event): void
    {
        $event->addScript('turnstile', 'js/scripts/front-end/captchas/turnstile/v0.js');
    }
}
