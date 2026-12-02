<?php

namespace Solspace\Freeform\Events\Integrations\ElementIntegrations;

/**
 * Dispatched after an element integration's element is validated.
 *
 * Replaces the legacy `ElementIntegrationInterface::EVENT_AFTER_VALIDATE` Yii event.
 */
class AfterValidateEvent extends ValidateEvent {}
