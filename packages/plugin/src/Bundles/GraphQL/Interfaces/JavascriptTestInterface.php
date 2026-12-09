<?php

namespace Solspace\Freeform\Bundles\GraphQL\Interfaces;

use CraftCms\Cms\Support\Facades\Gql;
use Solspace\Freeform\Bundles\GraphQL\Arguments\JavascriptTestArguments;
use Solspace\Freeform\Bundles\GraphQL\Types\Generators\JavascriptTestGenerator;
use Solspace\Freeform\Bundles\GraphQL\Types\JavascriptTestType;

/**
 * @coversNothing
 */
class JavascriptTestInterface extends AbstractInterface
{
    public static function getName(): string
    {
        return 'FreeformJavascriptTestInterface';
    }

    public static function getTypeClass(): string
    {
        return JavascriptTestType::class;
    }

    public static function getGeneratorClass(): string
    {
        return JavascriptTestGenerator::class;
    }

    public static function getDescription(): string
    {
        return 'Freeform Javascript Test GraphQL Interface';
    }

    public static function getFieldDefinitions(): array
    {
        return Gql::prepareFieldDefinitions(JavascriptTestArguments::getArguments(), static::getName());
    }
}
