<?php

namespace Solspace\Freeform\Bundles\GraphQL\Types;

use CraftCms\Cms\Gql\GqlEntityRegistry;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\FieldInterface;
use Solspace\Freeform\Fields\FieldInterface as FreeformFieldInterface;
use Solspace\Freeform\Library\Helpers\StringHelper;

class FieldType extends AbstractObjectType
{
    public static function getName(): string
    {
        return 'FreeformFieldType';
    }

    public static function getTypeDefinition(): Type
    {
        return FieldInterface::getType();
    }

    public static function resolveType($context = null): string
    {
        return GqlEntityRegistry::prefixTypeName(self::getType($context));
    }

    public static function getType(FreeformFieldInterface $field): string
    {
        return self::getTypeFromString($field->getType());
    }

    public static function getTypeFromString(string $typeName): string
    {
        return 'FreeformField_'.StringHelper::toPascalCase($typeName);
    }

    protected function resolve($source, $arguments, $context, ResolveInfo $resolveInfo): mixed
    {
        if ('values' === $resolveInfo->fieldName) {
            $resolveInfo->fieldName = 'value';
        }

        return parent::resolve($source, $arguments, $context, $resolveInfo);
    }
}
