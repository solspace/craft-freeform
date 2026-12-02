<?php

namespace Solspace\Freeform\Bundles\Notifications\TwigVariables;

use CraftCms\Cms\Support\Facades\ProjectConfig;
use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Events\Mailer\RenderEmailEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class GeneralVariables extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderEmailEvent::class, [$this, 'attachGeneralVariables'])
        ;
    }

    public function attachGeneralVariables(RenderEmailEvent $event): void
    {
        $variables = [
            'systemName' => ProjectConfig::get('email.fromName'),
            'systemEmail' => ProjectConfig::get('email.fromEmail'),
            'systemReplyToEmail' => ProjectConfig::get('email.replyToEmail'),
            'siteName' => Sites::getCurrentSite()->name,
            'siteHandle' => Sites::getCurrentSite()->handle,
            'dateMDY' => date('m/d/Y'),
            'dateDMY' => date('d/m/Y'),
            'dateLong' => date('F j, Y'),
            'time12' => date('g:i A'),
            'time24' => date('H:i'),
        ];

        $general = $event->getTwigVariable('general') ?? [];
        $general = array_merge($general, $variables);

        $event->setTwigVariable('general', $general);
    }
}
