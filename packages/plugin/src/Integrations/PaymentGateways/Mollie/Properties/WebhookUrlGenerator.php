<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Mollie\Properties;

use CraftCms\Cms\Support\Url;
use Solspace\Freeform\Attributes\Property\ValueGeneratorInterface;

class WebhookUrlGenerator implements ValueGeneratorInterface
{
    public function generateValue(?object $referenceObject, ?object $context): string
    {
        return Url::siteUrl('freeform/payments/mollie/webhook');
    }
}
