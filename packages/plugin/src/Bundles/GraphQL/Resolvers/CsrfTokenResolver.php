<?php

namespace Solspace\Freeform\Bundles\GraphQL\Resolvers;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Gql\Resolvers\Resolver;
use GraphQL\Type\Definition\ResolveInfo;
use Solspace\Freeform\Form\Form;

class CsrfTokenResolver extends Resolver
{
    public static function resolve($source, array $arguments, $context, ResolveInfo $resolveInfo): ?array
    {
        if (!$source instanceof Form) {
            return null;
        }

        $generalConfig = Cms::config();
        $isCsrfEnabled = $generalConfig->enableCsrfProtection;
        $csrfTokenName = $generalConfig->csrfTokenName;
        $csrfTokenValue = csrf_token();

        if (!$isCsrfEnabled || !$csrfTokenName || !$csrfTokenValue) {
            return null;
        }

        return [
            'name' => $csrfTokenName,
            'value' => $csrfTokenValue,
        ];
    }
}
