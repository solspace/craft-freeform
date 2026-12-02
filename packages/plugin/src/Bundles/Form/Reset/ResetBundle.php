<?php

namespace Solspace\Freeform\Bundles\Form\Reset;

use Solspace\Freeform\Events\Forms\BeforeResetEvent;
use Solspace\Freeform\Events\Forms\ResetEvent;
use Solspace\Freeform\Fields\Implementations\HiddenField;
use Solspace\Freeform\Fields\Interfaces\NoStorageInterface;
use Solspace\Freeform\Fields\Interfaces\PersistentValueInterface;
use Solspace\Freeform\Fields\Interfaces\StaticValueInterface;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class ResetBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeResetEvent::class, [$this, 'resetFieldValues'])
        ;
    }

    public function resetFieldValues(ResetEvent $event): void
    {
        if (!$event->isValid) {
            return;
        }

        $form = $event->getForm();
        foreach ($form->getLayout()->getFields() as $field) {
            if (
                $field instanceof HiddenField
                || $field instanceof StaticValueInterface
                || $field instanceof PersistentValueInterface
                || $field instanceof NoStorageInterface
            ) {
                continue;
            }

            $field->setValue(null);
        }
    }
}
