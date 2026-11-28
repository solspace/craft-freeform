<?php

namespace Solspace\Freeform\Form\Settings\Implementations\Options;

use Solspace\Freeform\Attributes\Property\Implementations\Options\Option;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionsGeneratorInterface;
use Solspace\Freeform\Attributes\Property\Property;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Helpers\ColorHelper;

class FormStatusOptions implements OptionsGeneratorInterface
{
    public function fetchOptions(?Property $property): OptionCollection
    {
        $collection = new OptionCollection();
        $statuses = DB::table('freeform_statuses')->orderBy('sortOrder')->get();
        $colors = array_change_key_case(array_column(ColorHelper::getPalette(), 'value', 'label'));
        foreach ($statuses as $status) {
            $collection->add(new Option((string) $status->id, $status->name, color: $colors[$status->color] ?? null));
        }

        return $collection;
    }
}
