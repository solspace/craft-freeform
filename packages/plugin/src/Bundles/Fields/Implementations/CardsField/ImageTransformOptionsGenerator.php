<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\CardsField;

use CraftCms\Cms\Support\Facades\ImageTransforms;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionsGeneratorInterface;
use Solspace\Freeform\Attributes\Property\Property;

class ImageTransformOptionsGenerator implements OptionsGeneratorInterface
{
    public function fetchOptions(?Property $property): OptionCollection
    {
        $collection = new OptionCollection();

        $transforms = ImageTransforms::getAllTransforms();
        foreach ($transforms as $transform) {
            $collection->add($transform->handle, $transform->name);
        }

        return $collection;
    }
}
