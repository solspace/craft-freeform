<?php

namespace Solspace\Freeform\Bundles\Form\Context\Request;

use Solspace\Freeform\Events\Fields\TransformFromPostEvent;
use Solspace\Freeform\Events\Forms\GraphQLRequestEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\PersistentValueInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class GraphQLContext
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(GraphQLRequestEvent::class, [$this, 'handleRequest'])
        ;
    }

    public function handleRequest(GraphQLRequestEvent $event): void
    {
        $form = $event->getForm();
        $request = $event->getRequest();
        $arguments = $event->getArguments();

        if (!$form->isFormPosted() || !$form->isPagePosted()) {
            return;
        }

        if (app()->runningInConsole()) {
            return;
        }

        foreach ($form->getLayout()->getFields() as $field) {
            if ($field instanceof PersistentValueInterface || !$field->getContentGqlHandle()) {
                continue;
            }

            if (!$field->includeInGqlSchema()) {
                continue;
            }

            if ($field instanceof RepeaterField) {
                $field->acceptApiValue($arguments[$field->getContentGqlHandle()] ?? null);

                continue;
            }

            if (isset($arguments[$field->getContentGqlHandle()])) {
                $postedValue = $arguments[$field->getContentGqlHandle()];

                $event = app(FreeformDispatcher::class)->dispatch(
                    new TransformFromPostEvent($field, $postedValue)
                );

                if (!$event->isValid) {
                    return;
                }

                $field->setValue($event->getValue());
            } else {
                $field->setValue(null);
            }
        }
    }
}
