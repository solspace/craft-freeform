<?php

namespace Solspace\Freeform\Events\Integrations;

/**
 * Dispatched before a integration is saved. Replaces the legacy `IntegrationsService::EVENT_BEFORE_SAVE` Yii event.
 */
class BeforeSaveEvent extends SaveEvent {}
