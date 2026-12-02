<?php

namespace Solspace\Freeform\Bundles\Form\HiddenInputs;

use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\RenderAfterOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\SecurityHelper;

class ReturnUrlInput extends FeatureBundle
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
        $bag = $form->getProperties();

        if ($bag->get('returnUrl')) {
            $name = Form::RETURN_URI_KEY;
            $value = $this->getHashedUrl($bag->get('returnUrl'));
            $value = htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML401);

            $event->addChunk('<input type="hidden" name="'.$name.'" value="'.$value.'" />');
        }
    }

    public function attachToJson(OutputAsJsonEvent $event): void
    {
        $bag = $event->getForm()->getProperties();
        if ($bag->get('returnUrl')) {
            $event->add('returnUrl', $this->getHashedUrl($bag->get('returnUrl')));
        }
    }

    private function getHashedUrl($url): string
    {
        return SecurityHelper::hashData((string) $url);
    }
}
