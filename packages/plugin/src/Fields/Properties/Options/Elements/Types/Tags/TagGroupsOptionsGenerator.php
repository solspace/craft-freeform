<?php

namespace Solspace\Freeform\Fields\Properties\Options\Elements\Types\Tags;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionsGeneratorInterface;
use Solspace\Freeform\Attributes\Property\Property;

class TagGroupsOptionsGenerator implements OptionsGeneratorInterface
{
    public function fetchOptions(?Property $property): OptionCollection
    {
        $collection = new OptionCollection();

        if (!Schema::hasTable('taggroups')) {
            return $collection;
        }

        $groups = DB::table('taggroups')->orderBy('name')->get(['id', 'name']);
        foreach ($groups as $group) {
            $collection->add($group->id, $group->name);
        }

        return $collection;
    }
}
