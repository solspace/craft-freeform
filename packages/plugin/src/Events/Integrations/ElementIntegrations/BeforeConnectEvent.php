<?php

namespace Solspace\Freeform\Events\Integrations\ElementIntegrations;

/**
 * Dispatched before an element integration's element is saved. Set `isValid = false` to skip saving.
 *
 * Replaces the legacy `ElementIntegrationInterface::EVENT_BEFORE_CONNECT` Yii event.
 */
class BeforeConnectEvent extends ConnectEvent {}
