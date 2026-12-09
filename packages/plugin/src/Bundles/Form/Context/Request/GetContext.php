<?php

namespace Solspace\Freeform\Bundles\Form\Context\Request;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Fields\Interfaces\PersistentValueInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class GetContext
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterContextEvent::class, [$this, 'handleRequest'])
        ;
    }

    public function handleRequest(FormEventInterface $event): void
    {
        if (!Freeform::getInstance()->settings->isFillWithGet()) {
            return;
        }

        $form = $event->getForm();
        foreach ($form->getLayout()->getFields() as $field) {
            if (isset($_GET[$field->getHandle()])) {
                if ($field instanceof PersistentValueInterface || $field instanceof FileUploadInterface) {
                    continue;
                }

                $value = $_GET[$field->getHandle()];

                $field->setValue($value);
            }
        }
    }
}
