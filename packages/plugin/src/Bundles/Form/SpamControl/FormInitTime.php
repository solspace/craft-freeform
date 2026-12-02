<?php

namespace Solspace\Freeform\Bundles\Form\SpamControl;

use Solspace\Freeform\Bundles\Form\SaveForm\Events\SaveFormEvent;
use Solspace\Freeform\Events\Forms\BeforeResetEvent;
use Solspace\Freeform\Events\Forms\FormLoadedEvent;
use Solspace\Freeform\Events\Forms\ResetEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class FormInitTime extends FeatureBundle
{
    public const KEY = 'init-time';

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(FormLoadedEvent::class, [$this, 'handleFormLoaded'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeResetEvent::class, [$this, 'handleFormReset'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SaveFormEvent::class, [$this, 'cleanupOnSave'])
        ;
    }

    public function handleFormLoaded(FormLoadedEvent $event): void
    {
        $bag = $event->getForm()->getProperties();
        if (!$bag->get(self::KEY)) {
            $bag->set(self::KEY, time());
        }
    }

    public function handleFormReset(ResetEvent $event): void
    {
        $event->getForm()->getProperties()->set(self::KEY, time());
    }

    public function cleanupOnSave(SaveFormEvent $event): void
    {
        $event->getForm()->getProperties()->remove(self::KEY);
    }
}
