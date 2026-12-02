<?php

namespace Solspace\Freeform\Events\Statuses;

/**
 * Dispatched before a status is deleted. Replaces the legacy `StatusesService::EVENT_BEFORE_DELETE` Yii event.
 */
class BeforeDeleteEvent extends DeleteEvent {}
