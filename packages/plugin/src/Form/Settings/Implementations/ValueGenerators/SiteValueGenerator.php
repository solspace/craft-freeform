<?php

namespace Solspace\Freeform\Form\Settings\Implementations\ValueGenerators;

use CraftCms\Cms\Site\Sites;
use Solspace\Freeform\Attributes\Property\ValueGeneratorInterface;

class SiteValueGenerator implements ValueGeneratorInterface
{
    public function __construct(private Sites $sites) {}

    public function generateValue(?object $referenceObject, ?object $context): ?array
    {
        $isSessionAvailable = auth()->check();
        $sites = $isSessionAvailable
            ? $this->sites->getEditableSites()
            : $this->sites->getAllSites(false);

        return $sites->pluck('id')->all();
    }
}
