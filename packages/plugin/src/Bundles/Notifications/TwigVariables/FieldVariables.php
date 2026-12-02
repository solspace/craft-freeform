<?php

namespace Solspace\Freeform\Bundles\Notifications\TwigVariables;

use Solspace\Freeform\Events\Mailer\RenderEmailEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class FieldVariables extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderEmailEvent::class, [$this, 'attachUids'])
        ;
    }

    public function attachUids(RenderEmailEvent $event): void
    {
        $form = $event->getForm();

        $variables = [];
        foreach ($form->getLayout()->getFields() as $field) {
            $variables[$field->getUid()] = $field->getReadableOutputValue();
        }

        $fieldUids = $event->getTwigVariable('fieldUids') ?? [];
        $fieldUids = array_merge($fieldUids, $variables);

        $event->setTwigVariable('fieldUids', $fieldUids);
    }
}
