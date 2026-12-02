<?php

namespace Solspace\Freeform\Library\Integrations\OAuth;

use CraftCms\Cms\Support\Url;
use Solspace\Freeform\Attributes\Property\ValueGeneratorInterface;
use Solspace\Freeform\Models\IntegrationModel;

class ReturnURLValueGenerator implements ValueGeneratorInterface
{
    public function generateValue(?object $referenceObject, ?object $context): string
    {
        if ($context instanceof IntegrationModel) {
            if ($context->legacy) {
                return Url::cpUrl('freeform/oauth/authorize');
            }
        }

        return Url::siteUrl('freeform/oauth/callback');
    }
}
