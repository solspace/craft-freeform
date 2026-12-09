<?php

namespace Solspace\Freeform\Events\Statuses;

/**
 * Dispatched after a status has been saved. Replaces the legacy `StatusesService::EVENT_AFTER_SAVE` Yii event.
 */
class AfterSaveEvent extends SaveEvent {}
