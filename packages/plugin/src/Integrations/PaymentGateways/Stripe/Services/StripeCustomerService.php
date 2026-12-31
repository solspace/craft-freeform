<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services;

use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Stripe\Customer;

class StripeCustomerService
{
    public function getOrCreateCustomer(
        Stripe $integration,
        ?string $id,
        array $properties = [],
        ?string $checkoutKey = null,
    ): Customer {
        $customers = $integration->getStripeClient()->customers;

        if ($id) {
            return $customers->update($id, $properties);
        }

        // The supplied email is contact information. New checkouts get their own customer.
        $options = null === $checkoutKey ? null : ['idempotency_key' => 'freeform-customer-'.$checkoutKey];

        return $customers->create($properties, $options);
    }
}
