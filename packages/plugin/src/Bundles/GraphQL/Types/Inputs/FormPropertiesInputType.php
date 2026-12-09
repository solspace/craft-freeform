<?php

namespace Solspace\Freeform\Bundles\GraphQL\Types\Inputs;

use CraftCms\Cms\Gql\GqlEntityRegistry;
use CraftCms\Cms\Support\Facades\Gql;
use GraphQL\Type\Definition\InputObjectType;
use Solspace\Freeform\Bundles\GraphQL\Arguments\Inputs\DynamicNotificationInputArguments;

class FormPropertiesInputType extends InputObjectType
{
    public static function getName(): string
    {
        return 'FreeformFormPropertiesInputType';
    }

    public static function getType(): mixed
    {
        if ($inputType = GqlEntityRegistry::getEntity(self::getName())) {
            return $inputType;
        }

        $fields = Gql::prepareFieldDefinitions(array_merge(
            DynamicNotificationInputArguments::getArguments(),
        ), self::getName());

        return GqlEntityRegistry::createEntity(self::getName(), new self([
            'name' => self::getName(),
            'fields' => static function () use ($fields) {
                return $fields;
            },
        ]));
    }
}
