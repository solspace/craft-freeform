<?php

namespace Solspace\Freeform\Form\Settings\Implementations\ValueGenerators;

use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Attributes\Property\ValueGeneratorInterface;

class SiteUrlValueGenerator implements ValueGeneratorInterface
{
    public function generateValue(?object $referenceObject, ?object $context): string
    {
        return Sites::getCurrentSite()->getBaseUrl() ?? '';
    }
}
