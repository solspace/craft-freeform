<?php

namespace Solspace\Freeform\Events\Integrations;

/**
 * Dispatched after a integration has been deleted. Replaces the legacy `IntegrationsService::EVENT_AFTER_DELETE` Yii event.
 */
class AfterDeleteEvent extends DeleteEvent {}
