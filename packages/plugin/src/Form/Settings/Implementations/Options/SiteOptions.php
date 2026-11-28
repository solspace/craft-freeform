<?php

namespace Solspace\Freeform\Form\Settings\Implementations\Options;

use CraftCms\Cms\Site\Sites;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionsGeneratorInterface;
use Solspace\Freeform\Attributes\Property\Property;

class SiteOptions implements OptionsGeneratorInterface
{
    public function __construct(private Sites $sites) {}

    public function fetchOptions(?Property $property): OptionCollection
    {
        $options = new OptionCollection();

        $isSessionAvailable = auth()->check();
        $sites = $isSessionAvailable
            ? $this->sites->getEditableSites()
            : $this->sites->getAllSites(false);
        foreach ($sites as $site) {
            $options->add($site->id, $site->name);
        }

        return $options;
    }
}
