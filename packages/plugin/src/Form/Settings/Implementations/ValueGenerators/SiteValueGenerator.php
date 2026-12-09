<?php

namespace Solspace\Freeform\Form\Settings\Implementations\ValueGenerators;

use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Attributes\Property\ValueGeneratorInterface;

class SiteValueGenerator implements ValueGeneratorInterface
{
    public function generateValue(?object $referenceObject, ?object $context): ?array
    {
        $isSessionAvailable = !app()->runningInConsole() && session()->isStarted();
        $sites = (
            $isSessionAvailable
            ? Sites::getEditableSites()
            : Sites::getAllSites(false) // Passing false tells Craft to skip session checks
        )->all();

        return array_map(
            static fn ($site) => $site->id,
            $sites
        );
    }
}
