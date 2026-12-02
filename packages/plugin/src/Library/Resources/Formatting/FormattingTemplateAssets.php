<?php

namespace Solspace\Freeform\Library\Resources\Formatting;

use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;

/**
 * Maps Solspace sample formatting template directories to AbstractFormattingLegacyAsset twins.
 *
 * Used by Twig (`craft.freeform.registerFormattingAsset`) and CP form preview inlining.
 */
final class FormattingTemplateAssets
{
    /** @var array<string, class-string<AbstractFormattingLegacyAsset>> */
    public const MAP = [
        'bootstrap-5-dark' => Bootstrap5DarkLegacyAsset::class,
        'bootstrap-5-floating-labels' => Bootstrap5FloatingLabelsLegacyAsset::class,
        'bootstrap-5-light' => Bootstrap5LightLegacyAsset::class,
        'daisyui-5-dark' => DaisyUI5DarkLegacyAsset::class,
        'daisyui-5-light' => DaisyUI5LightLegacyAsset::class,
        'flexbox' => FlexboxLegacyAsset::class,
        'freeform-dark' => FreeformDarkLegacyAsset::class,
        'freeform-floating-labels' => FreeformFloatingLabelsLegacyAsset::class,
        'freeform-light' => FreeformLightLegacyAsset::class,
        'grid' => GridLegacyAsset::class,
        'tailwind-4-dark' => Tailwind4DarkLegacyAsset::class,
        'tailwind-4-light' => Tailwind4LightLegacyAsset::class,
    ];

    /**
     * @return null|class-string<AbstractFormattingLegacyAsset>
     */
    public static function classFor(string $templateOrDirectory): ?string
    {
        $directory = explode('/', str_replace('\\', '/', $templateOrDirectory), 2)[0];

        return self::MAP[$directory] ?? null;
    }

    public static function register(string $templateOrDirectory): void
    {
        $class = self::classFor($templateOrDirectory);
        if (null !== $class) {
            SoftAssetRegistrar::register($class);
        }
    }

    /**
     * File contents keyed by published URL path (no query), for CP preview CSP inlining.
     *
     * @return array<string, string>
     */
    public static function bundledContents(string $templateOrDirectory): array
    {
        $class = self::classFor($templateOrDirectory);
        if (null === $class) {
            return [];
        }

        /** @var AbstractFormattingLegacyAsset $asset */
        $asset = new $class();
        $out = [];
        foreach (array_merge($asset->stylesheets(), $asset->scripts()) as $file) {
            $path = $class::resolvePath($file);
            $url = $class::resolveUrl($file);
            if (!$path || !$url || !is_file($path)) {
                continue;
            }
            if (!\in_array(pathinfo($path, \PATHINFO_EXTENSION), ['js', 'css'], true)) {
                continue;
            }
            $out[explode('?', $url, 2)[0]] = file_get_contents($path);
        }

        return $out;
    }
}
