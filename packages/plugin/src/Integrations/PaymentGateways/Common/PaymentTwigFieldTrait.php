<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Common;

use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input\Boolean;

trait PaymentTwigFieldTrait
{
    #[Flag('admin-sensitive')]
    #[Boolean(
        label: 'Allow advanced Craft Twig in payment settings',
        instructions: 'Lets trusted payment descriptions and redirects use legacy Twig.',
    )]
    protected bool $allowAdvancedPaymentTwig = false;

    public function allowsAdvancedPaymentTwig(): bool
    {
        return $this->allowAdvancedPaymentTwig;
    }
}
