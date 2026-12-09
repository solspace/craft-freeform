<?php

namespace Solspace\Freeform\Fields\Traits;

use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Section;

trait SearchableSelectTrait
{
    #[Section('general')]
    #[Input\Boolean(
        label: 'Enable Search',
        instructions: 'Allow users to filter options by typing.',
        order: 5,
    )]
    protected bool $enableSearch = false;

    public function isEnableSearch(): bool
    {
        return $this->enableSearch;
    }

    public function getSearchableConfig(): array
    {
        return [
            'enabled' => $this->enableSearch,
            'placeholder' => \CraftCms\Cms\t('Search options...', [], 'freeform'),
            'noResults' => \CraftCms\Cms\t('No results found.', [], 'freeform'),
            'removeLabel' => \CraftCms\Cms\t('Remove {label}', [], 'freeform'),
            'toggleLabel' => \CraftCms\Cms\t('Show options', [], 'freeform'),
            'resultsLabel' => \CraftCms\Cms\t('{count} results available.', [], 'freeform'),
        ];
    }
}
