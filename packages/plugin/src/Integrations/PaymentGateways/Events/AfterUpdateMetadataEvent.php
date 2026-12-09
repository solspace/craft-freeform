<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Events;

/**
 * Dispatched once the submission has been stored, to attach submission metadata to the Stripe payment.
 *
 * Replaces the legacy `Stripe::EVENT_AFTER_UPDATE_PAYMENT_METADATA` Yii event.
 */
class AfterUpdateMetadataEvent extends UpdateMetadataEvent {}
