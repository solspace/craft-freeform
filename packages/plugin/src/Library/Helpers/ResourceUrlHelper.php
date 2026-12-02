<?php

namespace Solspace\Freeform\Library\Helpers;

use CraftCms\Cms\Support\Facades\Path;
use CraftCms\Cms\Support\Url;

/**
 * Publishes Freeform resource files without Yii's AssetManager.
 *
 * Also resolves Freeform `@freeform*` path aliases without Craft::getAlias().
 */
final class ResourceUrlHelper
{
    public static function publishedUrl(string $pathOrAlias, bool $publish = true, ?string $filePath = null): ?string
    {
        $source = self::resolvePath($pathOrAlias, $filePath);
        if (!$source || !is_file($source)) {
            return null;
        }

        $hash = substr(hash_file('sha256', $source) ?: sha1($source), 0, 16);
        $relative = 'cpresources/freeform/'.$hash.'/'.basename($source);
        $dest = public_path($relative);

        if ($publish && !is_file($dest)) {
            $dir = \dirname($dest);
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                return null;
            }
            if (!@copy($source, $dest)) {
                return null;
            }
        }

        return Url::siteUrl($relative);
    }

    /**
     * Resolves a Freeform/Craft-style alias to a filesystem path (dirs OK).
     */
    public static function alias(string $alias): string
    {
        $pluginRoot = \dirname(self::resourcesRoot());
        $resources = self::resourcesRoot();

        return match (true) {
            '@freeform-scripts' === $alias, str_starts_with($alias, '@freeform-scripts/') => $resources.'/js/scripts'.substr($alias, \strlen('@freeform-scripts')),
            '@freeform-styles' === $alias, str_starts_with($alias, '@freeform-styles/') => $resources.'/css'.substr($alias, \strlen('@freeform-styles')),
            '@freeform-resources' === $alias, str_starts_with($alias, '@freeform-resources/') => $resources.substr($alias, \strlen('@freeform-resources')),
            '@freeform-formatting-templates' === $alias, str_starts_with($alias, '@freeform-formatting-templates/') => $pluginRoot.'/templates/_templates/formatting'.substr($alias, \strlen('@freeform-formatting-templates')),
            '@freeform' === $alias => $pluginRoot,
            str_starts_with($alias, '@freeform/') => $pluginRoot.substr($alias, \strlen('@freeform')),
            '@templates' === $alias, str_starts_with($alias, '@templates/') => rtrim(Path::siteTemplates(), '/').substr($alias, \strlen('@templates')),
            default => $alias,
        };
    }

    public static function resolvePath(string $pathOrAlias, ?string $filePath = null): ?string
    {
        $resolved = self::alias($pathOrAlias);

        if (null !== $filePath && '' !== $filePath) {
            $resolved = rtrim($resolved, '/').'/'.ltrim($filePath, '/');
        }

        $real = realpath($resolved);

        return false === $real ? null : $real;
    }

    private static function resourcesRoot(): string
    {
        return \dirname(__DIR__, 2).'/Resources';
    }
}
