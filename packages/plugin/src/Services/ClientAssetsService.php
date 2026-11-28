<?php

namespace Solspace\Freeform\Services;

use craft\helpers\App;
use craft\helpers\Html;
use CraftCms\Cms\Support\Facades\HtmlStack;
use craft\web\View;
use GuzzleHttp\Exception\GuzzleException;

class ClientAssetsService
{
    private const BUILD_DIRECTORY = 'js/client';
    private const ENTRY_FILE = 'src/index.tsx';
    private const MANIFEST_FILE = 'manifest.json';
    private const DEFAULT_DEV_SERVER_URL = 'https://127.0.0.1:5173';
    private const DEFAULT_DEV_PROBE_URL = 'https://127.0.0.1:5173';

    private const ENV_ENABLED = 'FF_CLIENT_DEV_ENABLED';
    private const ENV_PROBE = 'FF_CLIENT_DEV_PROBE_URL';
    private const ENV_SERVER = 'FF_CLIENT_DEV_SERVER_URL';

    private ?array $manifest = null;
    private ?bool $devServerAvailable = null;

    public function registerAssets(View $view, string $resourceBaseUrl, string $resourceSourcePath, ?string $resourcePublishedPath = null): void
    {
        if ($this->registerDevServerAssets($view)) {
            return;
        }

        $manifest = $this->getManifest($resourceSourcePath);
        if (null !== $resourcePublishedPath) {
            $this->ensurePublishedFiles($manifest, $resourceSourcePath, $resourcePublishedPath);
        }
        $entry = $this->getChunk($manifest, self::ENTRY_FILE);

        $visited = [];
        $preloads = [];
        $stylesheets = [];

        $this->collectChunkGraph($manifest, self::ENTRY_FILE, $visited, $preloads, $stylesheets);

        foreach (array_keys($stylesheets) as $cssFile) {
            $view->registerCssFile(
                $this->buildAssetUrl($resourceBaseUrl, $cssFile),
                [],
                'ff-client-css:'.$cssFile
            );
        }

        foreach (array_keys($preloads) as $chunkFile) {
            $view->registerHtml(
                Html::beginTag('link', [
                    'rel' => 'modulepreload',
                    'href' => $this->buildAssetUrl($resourceBaseUrl, $chunkFile),
                ]),
                View::POS_HEAD,
                'ff-client-preload:'.$chunkFile
            );
        }

        // Do not append ?v= — Vite lazy chunks import this file without a query
        // string. A versioned URL is treated as a different module and re-boots
        // the entire CP app (skeleton → content blink) when those chunks load.
        // Craft 6's bridge mounts screen fragments after document parsing.
        // Ready callbacks wait for those fragments before the module reads its config.
        $view->registerJs(
            'import('.json_encode($this->buildAssetUrl($resourceBaseUrl, $entry['file'])).');',
            View::POS_READY,
            'ff-client-entry'
        );
    }

    public function registerNativeAssets(string $resourceBaseUrl, string $resourceSourcePath): void
    {
        $manifest = $this->getManifest($resourceSourcePath);
        $entry = $this->getChunk($manifest, self::ENTRY_FILE);
        $visited = $preloads = $stylesheets = [];
        $this->collectChunkGraph($manifest, self::ENTRY_FILE, $visited, $preloads, $stylesheets);

        foreach (array_keys($stylesheets) as $file) {
            HtmlStack::cssFile($this->buildAssetUrl($resourceBaseUrl, $file));
        }

        foreach (array_keys($preloads) as $file) {
            HtmlStack::linkTag([
                'rel' => 'modulepreload',
                'href' => $this->buildAssetUrl($resourceBaseUrl, $file),
            ]);
        }

        $entryUrl = json_encode($this->buildAssetUrl($resourceBaseUrl, $entry['file']), JSON_THROW_ON_ERROR);
        HtmlStack::js(<<<JS
            import('@craftcms/cp').then(({ getCpUrl, t, showSuccess, showNotice, showError }) => {
                document.body.classList.add("freeform-cp");
                const craft = window.Craft ??= {};
                craft.getCpUrl ??= getCpUrl;
                craft.t ??= (category, message, parameters) => t(message, parameters, category);
                craft.cp ??= {};
                craft.cp.displaySuccess ??= showSuccess;
                craft.cp.displayNotice ??= showNotice;
                craft.cp.displayError ??= showError;
                return import({$entryUrl});
            });
            JS);
    }

    /** Repair incomplete Craft snapshots, including chunks only used on navigation. */
    private function ensurePublishedFiles(array $manifest, string $sourcePath, string $publishedPath): void
    {
        $files = [];
        foreach ($manifest as $chunk) {
            $files = array_merge($files, [$chunk['file']], $chunk['css'] ?? [], $chunk['assets'] ?? []);
        }

        foreach (array_unique($files) as $file) {
            if (!\is_string($file) || str_starts_with($file, '/') || str_contains($file, '\\') || \in_array('..', explode('/', $file), true)) {
                throw new \RuntimeException('Invalid Freeform client asset path.');
            }
            $relative = self::BUILD_DIRECTORY.'/'.$file;
            $target = $publishedPath.'/'.$relative;
            if (is_file($target)) {
                continue;
            }
            $source = $sourcePath.'/'.$relative;
            if (!is_file($source)) {
                throw new \RuntimeException(\sprintf('Freeform client asset not found at "%s"', $source));
            }
            $directory = \dirname($target);
            if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new \RuntimeException(\sprintf('Cannot create Freeform client asset directory "%s"', $directory));
            }
            $temporary = tempnam($directory, '.ff-client-');
            if (false === $temporary) {
                throw new \RuntimeException('Cannot create a temporary Freeform client asset.');
            }

            try {
                if (!copy($source, $temporary) || !chmod($temporary, 0644) || !rename($temporary, $target)) {
                    throw new \RuntimeException(\sprintf('Cannot publish Freeform client asset "%s"', $file));
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }
    }

    private function registerDevServerAssets(View $view): bool
    {
        if (!$this->isDevModeEnabled() || !$this->isDevServerAvailable()) {
            return false;
        }

        $origin = $this->getDevServerUrl();

        $script = <<<JS
                import RefreshRuntime from '{$origin}/@react-refresh';
                RefreshRuntime.injectIntoGlobalHook(window);
                window.\$RefreshReg\$ = () => {};
                window.\$RefreshSig\$ = () => (type) => type;
                window.__vite_plugin_react_preamble_installed__ = true;
            JS;

        $view->registerScript(
            $script,
            View::POS_HEAD,
            ['type' => 'module'],
            'ff-vite-react-preamble'
        );

        $view->registerJsFile(
            $origin.'/@vite/client',
            [
                'type' => 'module',
                'position' => View::POS_HEAD,
            ],
            'ff-vite-client'
        );

        $view->registerJs(
            'import('.json_encode($origin.'/'.self::ENTRY_FILE).');',
            View::POS_READY,
            'ff-client-entry'
        );

        return true;
    }

    private function isDevModeEnabled(): bool
    {
        return App::env(self::ENV_ENABLED) ?? false;
    }

    private function isDevServerAvailable(): bool
    {
        if (null !== $this->devServerAvailable) {
            return $this->devServerAvailable;
        }

        try {
            $url = $this->getDevProbeUrl().'/@vite/client';
            $config = [
                'connect_timeout' => 0.5,
                'timeout' => 1.0,
                'http_errors' => false,
                'verify' => false,
            ];

            $response = \Craft::createGuzzleClient($config)->get($url);

            $this->devServerAvailable = 200 === $response->getStatusCode();
        } catch (GuzzleException|\Throwable) {
            $this->devServerAvailable = false;
        }

        return $this->devServerAvailable;
    }

    private function getDevServerUrl(): string
    {
        return App::env(self::ENV_SERVER) ?: self::DEFAULT_DEV_SERVER_URL;
    }

    private function getDevProbeUrl(): string
    {
        return App::env(self::ENV_PROBE) ?: self::DEFAULT_DEV_PROBE_URL;
    }

    private function getManifest(string $resourceSourcePath): array
    {
        if (null !== $this->manifest) {
            return $this->manifest;
        }

        $manifestPath = $resourceSourcePath.'/'.self::BUILD_DIRECTORY.'/'.self::MANIFEST_FILE;
        if (!is_file($manifestPath)) {
            throw new \RuntimeException(\sprintf('Freeform client manifest not found at "%s"', $manifestPath));
        }

        $contents = file_get_contents($manifestPath);
        $manifest = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        if (!\is_array($manifest)) {
            throw new \RuntimeException(\sprintf('Freeform client manifest at "%s" is invalid', $manifestPath));
        }

        $this->manifest = $manifest;

        return $this->manifest;
    }

    private function collectChunkGraph(
        array $manifest,
        string $chunkKey,
        array &$visited,
        array &$preloads,
        array &$stylesheets
    ): void {
        if (isset($visited[$chunkKey])) {
            return;
        }

        $visited[$chunkKey] = true;
        $chunk = $this->getChunk($manifest, $chunkKey);

        foreach ($chunk['css'] ?? [] as $cssFile) {
            $stylesheets[$cssFile] = true;
        }

        foreach ($chunk['imports'] ?? [] as $importKey) {
            $importChunk = $this->getChunk($manifest, $importKey);
            $preloads[$importChunk['file']] = true;

            $this->collectChunkGraph($manifest, $importKey, $visited, $preloads, $stylesheets);
        }
    }

    private function getChunk(array $manifest, string $chunkKey): array
    {
        if (isset($manifest[$chunkKey]) && \is_array($manifest[$chunkKey])) {
            return $manifest[$chunkKey];
        }

        foreach ($manifest as $manifestEntry) {
            if (!\is_array($manifestEntry)) {
                continue;
            }

            $file = $manifestEntry['file'] ?? null;
            $src = $manifestEntry['src'] ?? null;

            if ($file === $chunkKey || $src === $chunkKey) {
                return $manifestEntry;
            }
        }

        throw new \RuntimeException(\sprintf('Freeform client manifest entry "%s" is missing', $chunkKey));
    }

    private function buildAssetUrl(string $resourceBaseUrl, string $relativePath): string
    {
        $chunks = [
            rtrim($resourceBaseUrl, '/'),
            self::BUILD_DIRECTORY,
            ltrim($relativePath, '/'),
        ];

        return implode('/', $chunks);
    }
}
