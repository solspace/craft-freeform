<?php

namespace Solspace\Freeform\Form\Settings\Implementations\Options;

use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionsGeneratorInterface;
use Solspace\Freeform\Attributes\Property\Property;

class SiteOptions implements OptionsGeneratorInterface
{
    public function fetchOptions(?Property $property): OptionCollection
    {
        $options = new OptionCollection();

        $isSessionAvailable = !app()->runningInConsole() && session()->isStarted();
        $sites = $isSessionAvailable
            ? Sites::getEditableSites()
            : Sites::getAllSites(false); // Passing false tells Craft to skip session checks
        foreach ($sites as $site) {
            $options->add($site->id, $site->name);
        }

        return $options;
    }
}
