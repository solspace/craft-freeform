<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\PayPal\Services;

final class PayPalCheckoutException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $restart = false)
    {
        parent::__construct($message);
    }
}
