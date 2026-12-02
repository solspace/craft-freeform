<?php

namespace Solspace\Freeform\Library\Resources;

use craft\web\View;
use CraftCms\Cms\View\LegacyAssets\InternalAssetRegistry;
use CraftCms\Cms\View\LegacyAssets\LegacyAssetInterface;
use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/**
 * Registers {@see LegacyAssetInterface} twins on native CP pages.
 *
 * Prefer this over {@see View::registerAssetBundle()} when
 * {@see NativeCpRoutes::isEnabled()} or on always-native
 * controllers (diagnostics, statuses, …).
 */
final class SoftAssetRegistrar
{
    /**
     * @param class-string<LegacyAssetInterface>..$assets
     */
    public static function register(string ...$assets): void
    {
        $registry = app(InternalAssetRegistry::class);
        foreach ($assets as $asset) {
            $registry->register($asset);
        }
    }
}
