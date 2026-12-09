<?php

namespace Solspace\Freeform\Bundles\Form\Context\Request;

use Solspace\Freeform\Events\Fields\TransformFromPostEvent;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\PersistentValueInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class PostContext
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeHandleRequestEvent::class, [$this, 'handleRequest'])
        ;
    }

    public function handleRequest(HandleRequestEvent $event): void
    {
        $form = $event->getForm();
        $request = $event->getRequest();

        if ($form->isGraphQLPosted() || $form->isHeadlessPosted()) {
            return;
        }

        if (app()->runningInConsole()) {
            return;
        }

        if ($request->headers->get('Freeform-Preflight')) {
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

            $event = app(FreeformDispatcher::class)->dispatch(
                new TransformFromPostEvent($field, $postedValue)
            );

            if (!$event->isValid) {
                return;
            }

            $field->setValue($event->getValue());
        }
    }
}
