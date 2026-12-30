<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Common;

interface PaymentTwigFieldInterface extends PaymentFieldInterface
{
    public function allowsAdvancedPaymentTwig(): bool;

    public function setAdvancedPaymentTwigEnabled(bool $enabled): void;
}
