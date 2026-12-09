<?php

namespace Solspace\Freeform\Events\Integrations\ElementIntegrations;

/**
 * Dispatched before an element integration's element is validated. Set `isValid = false` to skip validation.
 *
 * Replaces the legacy `ElementIntegrationInterface::EVENT_BEFORE_VALIDATE` Yii event.
 */
class BeforeValidateEvent extends ValidateEvent {}
