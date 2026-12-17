<?php

namespace Solspace\Freeform\Bundles\Form\HiddenInputs;

use Solspace\Freeform\Bundles\Form\SaveForm\SaveFormsHelper;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\RenderAfterOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class SourceUrlInput extends FeatureBundle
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
        $sourceUrl = SaveFormsHelper::stripResumeCredentials(request()->fullUrl());
        $sourceUrl = htmlspecialchars($sourceUrl, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML401);

        $event->addChunk('<input type="hidden" name="'.Form::SOURCE_URL_KEY.'" value="'.$sourceUrl.'" />');
    }

    public function attachToJson(OutputAsJsonEvent $event): void
    {
        $event->add(Form::SOURCE_URL_KEY, SaveFormsHelper::stripResumeCredentials(request()->fullUrl()));
    }
}
