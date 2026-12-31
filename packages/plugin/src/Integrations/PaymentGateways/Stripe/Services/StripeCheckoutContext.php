<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Stripe\PaymentIntent;

final class StripeCheckoutContext
{
    public const CUSTOMER_METADATA = 'freeform_checkout_customer';

    public static function lockName(string $intentId): string
    {
        return 'freeform-stripe-checkout:'.$intentId;
    }

    public static function isIntentId(string $intentId): bool
    {
        return 1 === preg_match('/^pi_[a-zA-Z0-9_]+$/D', $intentId);
    }

    public static function requestedSite(Request $request): ?string
    {
        $site = $request->query('site');

        return \is_string($site) && '' !== $site ? Sites::getSiteByHandle($site)?->handle : null;
    }

    public static function paymentSite(PaymentIntent $intent): ?string
    {
        $scope = $intent->metadata->freeform_checkout ?? null;
        if (!\is_string($scope) || !preg_match('/^\d+:(\d+):\d+:\d+$/D', $scope, $matches)) {
            return null;
        }

        return Sites::getSiteById((int) $matches[1])?->handle;
    }

    public static function scope(Form $form, Stripe $integration, StripeField $field): string
    {
        return implode(':', [
            $form->getId(),
            $form->getSiteId() ?? Sites::getCurrentSite()->id,
            $integration->getId(),
            $field->getId(),
        ]);
    }

    public static function matchesSecret(PaymentIntent $intent, mixed $secret): bool
    {
        return \is_string($secret) && '' !== $secret && \is_string($intent->client_secret)
            && hash_equals($intent->client_secret, $secret);
    }

    public static function ownsCustomer(PaymentIntent $intent): bool
    {
        return \is_string($intent->customer) && '' !== $intent->customer
            && ($intent->metadata->{self::CUSTOMER_METADATA} ?? null) === $intent->customer;
    }
}
