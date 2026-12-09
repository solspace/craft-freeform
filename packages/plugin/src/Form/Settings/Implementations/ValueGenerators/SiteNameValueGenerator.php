<?php

namespace Solspace\Freeform\Form\Settings\Implementations\ValueGenerators;

use CraftCms\Cms\Cms;
use Solspace\Freeform\Attributes\Property\ValueGeneratorInterface;

class SiteNameValueGenerator implements ValueGeneratorInterface
{
    public function generateValue(?object $referenceObject, ?object $context): string
    {
        return Cms::systemName();
    }
}
