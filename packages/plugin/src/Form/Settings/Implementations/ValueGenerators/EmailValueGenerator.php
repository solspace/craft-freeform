<?php

namespace Solspace\Freeform\Form\Settings\Implementations\ValueGenerators;

use Solspace\Freeform\Attributes\Property\ValueGeneratorInterface;

use function CraftCms\Cms\craftAuth;

class EmailValueGenerator implements ValueGeneratorInterface
{
    public function generateValue(?object $referenceObject, ?object $context): mixed
    {
        $currentUser = craftAuth()->user();
        if (!$currentUser) {
            return null;
        }

        return $currentUser->email;
    }
}
