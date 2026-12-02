<?php

namespace Solspace\Freeform\Events\Statuses;

/**
 * Dispatched after a status has been deleted. Replaces the legacy `StatusesService::EVENT_AFTER_DELETE` Yii event.
 */
class AfterDeleteEvent extends DeleteEvent {}
