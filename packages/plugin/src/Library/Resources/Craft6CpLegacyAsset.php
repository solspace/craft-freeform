<?php

namespace Solspace\Freeform\Library\Resources;

use Solspace\Freeform\Resources\Bundles\Craft6CpBundle;

/**
 * Craft 6 asset definition replacing {@see Craft6CpBundle}.
 */
final class Craft6CpLegacyAsset extends AbstractFreeformLegacyAsset
{
    protected function scripts(): array
    {
        return [
            'js/scripts/cp/craft6/boolean-menu.js',
            'js/scripts/cp/craft6/native-post.js',
        ];
    }

    protected function stylesheets(): array
    {
        return ['css/cp/craft6.css', 'css/cp/admin-security.css'];
    }
}
