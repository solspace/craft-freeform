<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Common;

interface PaymentTwigFieldInterface
{
    public function allowsAdvancedPaymentTwig(): bool;
}
