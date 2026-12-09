<?php

namespace Solspace\Freeform\Bundles\Form\Context\Request;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Fields\Interfaces\PersistentValueInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class OverrideContext
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterContextEvent::class, [$this, 'handleOverride'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeHandleRequestEvent::class, [$this, 'handlePersistentFields'])
        ;
    }

    public function handleOverride(FormEventInterface $event): void
    {
        $form = $event->getForm();

        $overrideValues = $form->getProperties()->get('values');
        if (!\is_array($overrideValues)) {
            return;
        }

        foreach ($overrideValues as $field => $value) {
            $field = $form->get($field);
            if (!$field) {
                continue;
            }

            $field->setValue($value);
        }
    }

    public function handlePersistentFields(FormEventInterface $event): void
    {
        $form = $event->getForm();

        if ($form->isGraphQLPosted()) {
            return;
        }

        $persistentFields = $form->getLayout()->getFields(PersistentValueInterface::class);
        foreach ($persistentFields as $field) {
            // Trigger attribute compilation for persistent fields
            // This is necessary for handling value overrides
            $field->getAttributes();
        }

        $overrideValues = $form->getProperties()->get('values');
        if (!\is_array($overrideValues)) {
            return;
        }

        foreach ($overrideValues as $field => $value) {
            $field = $form->get($field);
            if (!$field instanceof PersistentValueInterface) {
                continue;
            }

            $field->setValue($value);
        }
    }
}
