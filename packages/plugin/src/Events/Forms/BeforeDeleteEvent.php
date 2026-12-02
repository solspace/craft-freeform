<?php

namespace Solspace\Freeform\Events\Forms;

/**
 * Dispatched before a form is deleted. Replaces the legacy `FormsService::EVENT_BEFORE_DELETE` Yii event.
 */
class BeforeDeleteEvent extends DeleteEvent {}
