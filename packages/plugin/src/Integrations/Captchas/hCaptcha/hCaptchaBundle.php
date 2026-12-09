<?php

namespace Solspace\Freeform\Integrations\Captchas\hCaptcha;

use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class hCaptchaBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(CollectScriptsEvent::class, [$this, 'collectScripts'])
        ;
    }

    public function collectScripts(CollectScriptsEvent $event): void
    {
        $event->addScript('hcaptcha.invisible', 'js/scripts/front-end/captchas/hcaptcha/invisible.js');
        $event->addScript('hcaptcha.checkbox', 'js/scripts/front-end/captchas/hcaptcha/checkbox.js');
    }
}
