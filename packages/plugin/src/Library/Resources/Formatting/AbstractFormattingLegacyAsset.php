<?php

namespace Solspace\Freeform\Library\Resources\Formatting;

use CraftCms\Cms\View\HtmlStack;
use CraftCms\Cms\View\LegacyAssets\LegacyAssetInterface;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;

/**
 * Craft 6 base for sample formatting-template CSS/JS (site + CP form preview).
 *
 * Publishes `_main.css` / `_main.js` from `@freeform-formatting-templates/{dir}` via
 * HtmlStack + ResourceUrlHelper (no Yii AssetManager / craft\web\AssetBundle).
 */
abstract class AbstractFormattingLegacyAsset implements LegacyAssetInterface
{
    public array $depends = [];

    /** Directory name under `@freeform-formatting-templates` (e.g. `freeform-light`). */
    abstract public static function templateDirectory(): string;

    public function register(HtmlStack $htmlStack): void
    {
        foreach ($this->stylesheets() as $stylesheet) {
            $url = static::resolveUrl($stylesheet);
            if ($url) {
                $htmlStack->cssFile($url);
            }
        }

        foreach ($this->scripts() as $script) {
            $url = static::resolveUrl($script);
            if ($url) {
                $htmlStack->jsFile($url);
            }
        }
    }

    /**
     * @return list<string> Relative paths under the formatting template directory
     */
    public function scripts(): array
    {
        return ['_main.js'];
    }

    /**
     * @return list<string> Relative paths under the formatting template directory
     */
    public function stylesheets(): array
    {
        return ['_main.css'];
    }

    public static function resolveUrl(string $file): ?string
    {
        return ResourceUrlHelper::publishedUrl(
            '@freeform-formatting-templates/'.static::templateDirectory(),
            true,
            $file,
        );
    }

    public static function resolvePath(string $file): ?string
    {
        return ResourceUrlHelper::resolvePath(
            '@freeform-formatting-templates/'.static::templateDirectory(),
            $file,
        );
    }
}
