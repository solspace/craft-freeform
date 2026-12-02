<?php

namespace Solspace\Freeform\Fields\Properties\Options\Elements\Properties\OptionsGenerators;

use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionsGeneratorInterface;
use Solspace\Freeform\Attributes\Property\Property;

class SiteIdOptionsGenerator implements OptionsGeneratorInterface
{
    public function fetchOptions(?Property $property): OptionCollection
    {
        $collection = new OptionCollection();

        $sites = Sites::getAllSites(false)->all(); // Passing false tells Craft to skip session checks
        foreach ($sites as $site) {
            $collection->add($site->id, $site->name);
        }

        return $collection;
    }
}
