<?php

namespace Solspace\Freeform\Form\Settings\Implementations\Options;

use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionsGeneratorInterface;
use Solspace\Freeform\Attributes\Property\Property;
use Solspace\Freeform\Bundles\Form\Limiting\FormLimiting;

class FormLimitingOptions implements OptionsGeneratorInterface
{
    public function fetchOptions(?Property $property): OptionCollection
    {
        return (new OptionCollection())
            ->add(
                FormLimiting::NO_LIMIT,
                \CraftCms\Cms\t('No restrictions', [], 'freeform'),
            )
            ->add(
                FormLimiting::NO_LIMIT_LOGGED_IN_USERS_ONLY,
                \CraftCms\Cms\t('Logged-in users — unlimited', [], 'freeform'),
            )
            ->add(
                FormLimiting::LIMIT_ONCE_PER_LOGGED_IN_USERS_ONLY,
                \CraftCms\Cms\t('Logged-in users — once per form', [], 'freeform'),
            )
            ->add(
                FormLimiting::LIMIT_ONCE_PER_EMAIL,
                \CraftCms\Cms\t('Anyone — once per email', [], 'freeform'),
            )
            ->add(
                FormLimiting::LIMIT_ONCE_PER_USER_OR_COOKIE,
                \CraftCms\Cms\t('Anyone — once per user or cookie', [], 'freeform'),
            )
            ->add(
                FormLimiting::LIMIT_ONCE_PER_USER_OR_IP_OR_COOKIE,
                \CraftCms\Cms\t('Anyone — once per user, IP, or cookie', [], 'freeform'),
            )
        ;
    }
}
