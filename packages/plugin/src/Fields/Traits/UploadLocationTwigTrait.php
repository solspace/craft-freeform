<?php

namespace Solspace\Freeform\Fields\Traits;

use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input\Boolean;

trait UploadLocationTwigTrait
{
    #[Flag('admin-sensitive')]
    #[Boolean(
        label: 'Allow advanced Craft Twig in upload locations',
        instructions: 'Lets trusted upload paths use Craft variables and functions.',
    )]
    protected bool $allowAdvancedUploadLocationTwig = false;

    public function allowsAdvancedUploadLocationTwig(): bool
    {
        return $this->allowAdvancedUploadLocationTwig;
    }
}
