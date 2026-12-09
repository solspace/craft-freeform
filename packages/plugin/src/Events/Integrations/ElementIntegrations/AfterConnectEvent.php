<?php

namespace Solspace\Freeform\Events\Integrations\ElementIntegrations;

/**
 * Dispatched after an element integration's element has been saved.
 *
 * Replaces the legacy `ElementIntegrationInterface::EVENT_AFTER_CONNECT` Yii event.
 */
class AfterConnectEvent extends ConnectEvent {}
