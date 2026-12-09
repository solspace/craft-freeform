<?php

namespace Solspace\Freeform\Bundles\GraphQL\Arguments;

use CraftCms\Cms\Gql\Arguments\Arguments;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\DynamicNotificationInterface;

class FormPropertiesArguments extends Arguments
{
    public static function getArguments(): array
    {
        return [
            'dynamicNotification' => [
                'name' => 'dynamicNotification',
                'type' => DynamicNotificationInterface::getType(),
                'description' => 'Allows using a dynamic template level notification for a more fine-grained control.',
            ],
        ];
    }
}
