<?php

namespace Solspace\Freeform\Bundles\Persistence\ContentTables;

use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Form\Managers\ContentManager;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class FormContentTable extends FeatureBundle
{
    public function __construct()
    {
        app(FreeformDispatcher::class)->listen(UpsertPersistFormEvent::class, function (UpsertPersistFormEvent $event): void {
            if (!$event->deferContentTable) {
                $this->createContentTable($event);
            }
        });
    }

    public static function getPriority(): int
    {
        return 305;
    }

    public function createContentTable(PersistFormEvent $event): void
    {
        $form = $event->getForm();
        if (!$form || !$form->getId() || $event->hasErrors()) {
            return;
        }

        $fields = $event->getFieldRecords();

        $contentManager = new ContentManager($form, $fields);
        $contentManager->performDatabaseColumnAlterations();
    }
}
