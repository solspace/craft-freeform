<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Events;

/**
 * Dispatched while the Stripe payment metadata is being compiled.
 *
 * Replaces the legacy `Stripe::EVENT_UPDATE_PAYMENT_METADATA` Yii event.
 */
class BeforeUpdateMetadataEvent extends UpdateMetadataEvent {}
