<?php

namespace Solspace\Freeform\Bundles\GraphQL\Types\Inputs;

use CraftCms\Cms\Gql\GqlEntityRegistry;
use CraftCms\Cms\Support\Facades\Gql;
use GraphQL\Type\Definition\InputObjectType;
use Solspace\Freeform\Bundles\GraphQL\Arguments\DynamicNotificationArguments;

class DynamicNotificationInputType extends InputObjectType
{
    public static function getName(): string
    {
        return 'FreeformDynamicNotificationInputType';
    }

    public static function getType(): mixed
    {
        if ($inputType = GqlEntityRegistry::getEntity(self::getName())) {
            return $inputType;
        }

        $fields = Gql::prepareFieldDefinitions(DynamicNotificationArguments::getArguments(), self::getName());

        return GqlEntityRegistry::createEntity(self::getName(), new self([
            'name' => self::getName(),
            'fields' => static function () use ($fields) {
                return $fields;
            },
        ]));
    }
}
