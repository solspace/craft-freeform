<?php

namespace Solspace\Freeform\Events\Integrations;

/**
 * Dispatched before a integration is deleted. Replaces the legacy `IntegrationsService::EVENT_BEFORE_DELETE` Yii event.
 */
class BeforeDeleteEvent extends DeleteEvent {}
