<?php

namespace Solspace\Freeform\Bundles\Form\Security;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\FormLoadedEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\CryptoHelper;

class FormSecret extends FeatureBundle
{
    public const KEY = 'secret';

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(FormLoadedEvent::class, [$this, 'addSecret'])
        ;
    }

    public static function get(Form $form)
    {
        return $form->getProperties()->get(self::KEY);
    }

    public function addSecret(FormEventInterface $event): void
    {
        $secret = CryptoHelper::getUniqueToken(20);
        $event->getForm()->getProperties()->set(self::KEY, $secret);
    }
}
