<?php

namespace Solspace\Freeform\Events\Integrations;

/**
 * Dispatched after a integration has been saved. Replaces the legacy `IntegrationsService::EVENT_AFTER_SAVE` Yii event.
 */
class AfterSaveEvent extends SaveEvent {}
