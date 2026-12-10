<?php

namespace Solspace\Freeform\Library\Resources;

use CraftCms\Cms\View\HtmlStack;
use CraftCms\Cms\View\LegacyAssets\CpAsset;
use CraftCms\Cms\View\LegacyAssets\LegacyAssetInterface;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;

/**
 * Craft 6 base for Freeform CP assets.
 *
 * Publishes Freeform CP JS/CSS via {@see HtmlStack} + {@see ResourceUrlHelper}
 * (direct HtmlStack registration).
 *
 * Absolute http(s) stylesheet URLs are registered as-is (e.g. Font Awesome kit CSS).
 */
abstract class AbstractFreeformLegacyAsset implements LegacyAssetInterface
{
    public array $depends = [
        CpAsset::class,
        ControlPanelApiLegacyAsset::class,
    ];

    public function register(HtmlStack $htmlStack): void
    {
        foreach ($this->stylesheets() as $stylesheet) {
            $url = self::resolveUrl($stylesheet);
            if ($url) {
                $htmlStack->cssFile($url);
            }
        }

        foreach ($this->scripts() as $script) {
            $url = self::resolveUrl($script);
            if ($url) {
                $htmlStack->jsFile($url);
            }
        }
    }

    public static function resolveUrl(string $pathOrUrl): ?string
    {
        if (str_starts_with($pathOrUrl, 'https://') || str_starts_with($pathOrUrl, 'http://')) {
            return $pathOrUrl;
        }

        return ResourceUrlHelper::publishedUrl('@freeform-resources', true, $pathOrUrl);
    }

    /**
     * @return list<string> Paths under `@freeform-resources`, or absolute http(s) URLs
     */
    abstract protected function scripts(): array;

    /**
     * @return list<string> Paths under `@freeform-resources`, or absolute http(s) URLs
     */
    abstract protected function stylesheets(): array;
}
