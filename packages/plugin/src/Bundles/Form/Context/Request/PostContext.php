<?php

namespace Solspace\Freeform\Bundles\Form\Context\Request;

use Solspace\Freeform\Events\Fields\TransformValueEvent;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\PersistentValueInterface;
use Solspace\Freeform\Form\Form;
use yii\base\Event;

class PostContext
{
    public function __construct()
    {
        Event::on(Form::class, Form::EVENT_BEFORE_HANDLE_REQUEST, [$this, 'handleRequest']);
    }

    public function handleRequest(HandleRequestEvent $event): void
    {
        $form = $event->getForm();
        $request = $event->getRequest();

        if ($form->isGraphQLPosted() || $form->isHeadlessPosted()) {
            return;
        }

        if ($request->isConsoleRequest) {
            return;
        }

        if ($request->getHeaders()->get('Freeform-Preflight')) {
            return;
        }

        if ('POST' !== $request->getMethod() || (!$form->isPagePosted() && !$form->isNavigatingBack())) {
            return;
        }

        $page = $form->getCurrentPage();
        if ($form->isNavigatingBack()) {
            $page = $form->getNextPage();
        }

        foreach ($page->getFields() as $field) {
            if ($field instanceof PersistentValueInterface || !$field->getHandle()) {
                continue;
            }

            $postedValue = $request->post($field->getHandle());
            if ($field instanceof RepeaterField) {
                $field->acceptPost($postedValue);

                continue;
            }

            $event = new TransformValueEvent($field, $postedValue);
            Event::trigger(FieldInterface::class, FieldInterface::EVENT_TRANSFORM_FROM_POST, $event);

            if (!$event->isValid) {
                return;
            }

            $field->setValue($event->getValue());
        }
    }
}
