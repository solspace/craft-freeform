<?php

namespace Solspace\Freeform\Bundles\Form\HiddenInputs;

use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\RenderAfterOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class AnchorTag extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderAfterOpenTagEvent::class, [$this, 'attachInput'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(OutputAsJsonEvent::class, [$this, 'attachToJson'])
        ;
    }

    public function attachInput(RenderTagEvent $event): void
    {
        $form = $event->getForm();

        if (Freeform::getInstance()->forms->isAutoscrollToErrorsEnabled()) {
            $event->addChunk('<div id="'.$form->getAnchor().'" data-scroll-anchor></div>');
        }
    }

    public function attachToJson(OutputAsJsonEvent $event): void
    {
        $event->add('anchor', $event->getForm()->getAnchor());
    }
}
