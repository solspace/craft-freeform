<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Common;

use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;

trait PaymentTwigFieldTrait
{
    #[Flag(Flag::ADMIN_SENSITIVE)]
    #[VisibilityFilter('typeof uid === "string" && Boolean(context.config.metadata.freeform.canManageLegacyFormTwig)')]
    #[Input\Boolean(
        label: 'Allow advanced Twig',
        instructions: 'Lets this payment field use broader Twig access in descriptions, subscription product names, and redirect overrides.',
    )]
    protected bool $allowAdvancedPaymentTwig = false;

    private bool $advancedPaymentTwigEnabled = false;

    public function allowsAdvancedPaymentTwig(): bool
    {
        return $this->advancedPaymentTwigEnabled;
    }

    public function setAdvancedPaymentTwigEnabled(bool $enabled): void
    {
        $this->allowAdvancedPaymentTwig = $this->advancedPaymentTwigEnabled = $enabled;
    }
}
