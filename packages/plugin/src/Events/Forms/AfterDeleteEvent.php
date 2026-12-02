<?php

namespace Solspace\Freeform\Events\Forms;

/**
 * Dispatched after a form has been deleted. Replaces the legacy `FormsService::EVENT_AFTER_DELETE` Yii event.
 */
class AfterDeleteEvent extends DeleteEvent {}
