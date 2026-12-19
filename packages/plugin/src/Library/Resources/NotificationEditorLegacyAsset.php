<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\NotificationEditorBundle;

/**
 * Craft 6 asset definition replacing {@see NotificationEditorBundle}.
 */
final class NotificationEditorLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return [
            'js/external/ace@1.41.0/ace.min.js',
            'js/external/ace@1.41.0/mode-twig.min.js',
            'js/external/ace@1.41.0/theme-textmate.min.js',
            'js/scripts/cp/notifications/editor.js',
        ];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/notifications/editor.css'];
    }
}
