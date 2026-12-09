<?php

namespace Solspace\Freeform\Bundles\Mcp;

use CraftCms\Cms\Mcp\CapabilityRegistry;

final class McpRegistration
{
    public static function register(): void
    {
        app(CapabilityRegistry::class)->register(
            FormTools::class,
            FieldChangeTools::class,
            DeliveryTools::class,
            LayoutTools::class,
            WorkflowTools::class,
            TranslationTools::class,
            SubmissionTools::class,
        );
    }
}
