<?php

namespace Solspace\Freeform\Integrations\Captchas\ReCaptcha;

use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class ReCaptchaBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(CollectScriptsEvent::class, [$this, 'collectScripts'])
        ;
    }

    public function collectScripts(CollectScriptsEvent $event): void
    {
        $event->addScript('recaptcha.v2-invisible', 'js/scripts/front-end/captchas/recaptcha/v2-invisible.js');
        $event->addScript('recaptcha.v2-checkbox', 'js/scripts/front-end/captchas/recaptcha/v2-checkbox.js');
        $event->addScript('recaptcha.v3', 'js/scripts/front-end/captchas/recaptcha/v3.js');
    }
}
