<?php

namespace Solspace\Freeform\Events\Forms;

/**
 * Dispatched when a form was created or updated and its related data should be persisted.
 */
class UpsertPersistFormEvent extends PersistFormEvent
{
    public bool $deferContentTable = false;
}
