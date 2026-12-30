<?php

namespace Solspace\Freeform\Fields\Traits;

use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;

trait UploadLocationTwigTrait
{
    #[Flag(Flag::ADMIN_SENSITIVE)]
    #[VisibilityFilter('typeof uid === "string" && Boolean(context.config.metadata.freeform.canManageAdvancedUploadLocationTwig) && (properties.allowAdvancedUploadLocationTwig || !Array.isArray(properties.tableLayout) || properties.tableLayout.some(column => column.type === "file"))')]
    #[Input\Boolean(
        label: 'Allow advanced Craft Twig',
        instructions: 'Lets form editors use Craft functions and queries that can access site data in upload locations. Enable only if needed. Standard Freeform variables work with either setting.',
        order: 2,
    )]
    protected bool $allowAdvancedUploadLocationTwig = false;

    private bool $advancedUploadLocationTwigEnabled = false;

    public function setAdvancedUploadLocationTwigEnabled(bool $enabled): void
    {
        $this->allowAdvancedUploadLocationTwig = $enabled;
        $this->advancedUploadLocationTwigEnabled = $enabled;
    }

    public function allowsAdvancedUploadLocationTwig(): bool
    {
        return $this->advancedUploadLocationTwigEnabled;
    }
}
