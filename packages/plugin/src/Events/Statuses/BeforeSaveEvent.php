<?php

namespace Solspace\Freeform\Events\Statuses;

/**
 * Dispatched before a status is saved. Replaces the legacy `StatusesService::EVENT_BEFORE_SAVE` Yii event.
 */
class BeforeSaveEvent extends SaveEvent {}
