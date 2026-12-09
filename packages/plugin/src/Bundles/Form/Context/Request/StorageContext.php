<?php

namespace Solspace\Freeform\Bundles\Form\Context\Request;

use Solspace\Freeform\Bundles\Form\SaveForm\Events\LoadFormEvent;
use Solspace\Freeform\Events\Fields\TransformFromStorageEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\AfterHandleRequestEvent;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\BeforeResetEvent;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Events\Forms\QuickLoadEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Forms\ResetEvent;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\PersistentValueInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class StorageContext
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterContextEvent::class, [$this, 'loadStoredValues'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeHandleRequestEvent::class, [$this, 'loadStoredValues'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(QuickLoadEvent::class, [$this, 'loadStoredValues'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(LoadFormEvent::class, [$this, 'loadStoredValues'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterHandleRequestEvent::class, [$this, 'storeCurrentValues'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeResetEvent::class, [$this, 'handleReset'])
        ;
    }

    public function loadStoredValues(FormEventInterface $event): void
    {
        $form = $event->getForm();

        $bag = $form->getProperties();
        $storedValues = $bag->get(Form::PROPERTY_STORED_VALUES, []);
        if (empty($storedValues)) {
            return;
        }

        foreach ($form->getLayout()->getFields() as $field) {
            if ($field instanceof PersistentValueInterface) {
                continue;
            }

            // Keep posted row keys and item errors when rerendering a failed Repeater.
            if ($event instanceof RegisterContextEvent && $field instanceof RepeaterField && $field->hasErrors()) {
                continue;
            }

            if (!\array_key_exists($field->getHandle(), $storedValues)) {
                continue;
            }

            $value = $storedValues[$field->getHandle()];

            $event = app(FreeformDispatcher::class)->dispatch(
                new TransformFromStorageEvent($field, $value)
            );

            $field->setValue($event->getValue());
        }
    }

    public function storeCurrentValues(HandleRequestEvent $event): void
    {
        $form = $event->getForm();
        if (!$form->isFormPosted() || (!$form->isPagePosted() && !$form->isNavigatingBack())) {
            return;
        }

        $bag = $form->getProperties();
        $storedValues = $bag->get(Form::PROPERTY_STORED_VALUES, []);

        $page = $form->getCurrentPage();
        if ($form->isNavigatingBack()) {
            $page = $form->getNextPage();
        }

        foreach ($page->getFields() as $field) {
            if (!$field->getHandle()) {
                continue;
            }

            $storedValues[$field->getHandle()] = $field instanceof RepeaterField ? $field->getItems() : $field->getValue();
        }

        $bag->set(Form::PROPERTY_STORED_VALUES, $storedValues);
    }

    public function handleReset(ResetEvent $event): void
    {
        if (!$event->isValid) {
            return;
        }

        $form = $event->getForm();
        $form->getProperties()->set(Form::PROPERTY_STORED_VALUES, []);
    }
}
