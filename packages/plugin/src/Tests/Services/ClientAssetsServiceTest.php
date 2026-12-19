<?php

namespace Solspace\Freeform\Tests\Services;

use CraftCms\Cms\View\Enums\Position;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Services\ClientAssetsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(ClientAssetsService::class)]
class ClientAssetsServiceTest extends TestCase
{
    use UsesCraft6Container;

    public function testIncompletePublishedAssetsAreRepairedBeforeRegisteringTheirUrls(): void
    {
        $resources = \dirname(__DIR__, 2).'/Resources';
        $published = sys_get_temp_dir().'/freeform-client-published-'.bin2hex(random_bytes(8));
        mkdir($published.'/js/client/assets', 0775, true);
        file_put_contents($published.'/js/client/manifest.json', '{}');
        $manifest = json_decode(file_get_contents($resources.'/js/client/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);
        $view = $this->createMock(ClientAssetView::class);
        $view->expects(self::atLeastOnce())->method('registerCssFile')->willReturnCallback(static function () use ($manifest, $published): void {
            foreach ($manifest as $chunk) {
                foreach (array_merge([$chunk['file']], $chunk['css'] ?? [], $chunk['assets'] ?? []) as $file) {
                    self::assertFileExists($published.'/js/client/'.$file);
                }
            }
        });
        $previous = $_SERVER['FF_CLIENT_DEV_ENABLED'] ?? null;
        $_SERVER['FF_CLIENT_DEV_ENABLED'] = false;

        try {
            $service = new ClientAssetsService();
            $service->registerAssets($view, 'https://example.test/assets', $resources, $published);
            $entry = $published.'/js/client/'.$manifest['src/index.tsx']['file'];
            touch($entry, 1000000000);
            // A complete published copy is reused, including its lazy chunks.
            $service->registerAssets($view, 'https://example.test/assets', $resources, $published);
            clearstatcache(true, $entry);
            self::assertSame(1000000000, filemtime($entry));
        } finally {
            if (null === $previous) {
                unset($_SERVER['FF_CLIENT_DEV_ENABLED']);
            } else {
                $_SERVER['FF_CLIENT_DEV_ENABLED'] = $previous;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($published, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($published);
        }
    }

    public function testCommittedManifestCanRegisterProductionAssets(): void
    {
        $resources = \dirname(__DIR__, 2).'/Resources';
        $manifest = json_decode(file_get_contents($resources.'/js/client/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('src/index.tsx', $manifest);
        $entry = $manifest['src/index.tsx'];
        $stylesheets = $this->collectStylesheets($manifest, 'src/index.tsx');
        $view = $this->createMock(ClientAssetView::class);
        $registeredCss = [];
        $view->expects(self::exactly(\count($stylesheets)))->method('registerCssFile')->willReturnCallback(static function (string $url, array $options, string $key) use (&$registeredCss, $resources): void {
            self::assertStringStartsWith('https://example.test/assets/js/client/', $url);
            $file = substr($url, \strlen('https://example.test/assets/'));
            self::assertFileExists($resources.'/'.$file);
            self::assertSame([], $options);
            self::assertSame('ff-client-css:'.substr($file, \strlen('js/client/')), $key);
            self::assertNotContains($url, $registeredCss);
            $registeredCss[] = $url;
        });
        $view->expects(self::never())->method('registerJsFile');
        $view->expects(self::once())->method('registerJs')->with(
            self::callback(static function (string $script) use ($entry): bool {
                self::assertStringStartsWith('import(', $script);
                self::assertStringEndsWith(');', $script);

                return json_decode(substr($script, 7, -2), true, flags: \JSON_THROW_ON_ERROR)
                    === 'https://example.test/assets/js/client/'.$entry['file'];
            }),
            Position::Ready->value,
            'ff-client-entry'
        );

        $previous = $_SERVER['FF_CLIENT_DEV_ENABLED'] ?? null;
        $_SERVER['FF_CLIENT_DEV_ENABLED'] = false;

        try {
            (new ClientAssetsService())->registerAssets($view, 'https://example.test/assets', $resources);
            foreach ($stylesheets as $file) {
                self::assertContains('https://example.test/assets/js/client/'.$file, $registeredCss);
            }
        } finally {
            if (null === $previous) {
                unset($_SERVER['FF_CLIENT_DEV_ENABLED']);
            } else {
                $_SERVER['FF_CLIENT_DEV_ENABLED'] = $previous;
            }
        }
    }

    public function testNativeScreenRegistersStylesWithoutStartingTheClient(): void
    {
        $resources = \dirname(__DIR__, 2).'/Resources';
        $manifest = json_decode(file_get_contents($resources.'/js/client/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);
        $view = $this->createMock(ClientAssetView::class);
        $view->expects(self::atLeastOnce())->method('registerCssFile');
        $view->expects(self::never())->method('registerJs');

        $entry = (new ClientAssetsService())->prepareAssets($view, 'https://example.test/assets', $resources);

        self::assertSame('https://example.test/assets/js/client/'.$manifest['src/index.tsx']['file'], $entry);
    }

    public function testAllManifestReferencesResolveToCommittedBuildFiles(): void
    {
        $build = \dirname(__DIR__, 2).'/Resources/js/client';
        $manifest = json_decode(file_get_contents($build.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);
        foreach ($manifest as $key => $chunk) {
            foreach (array_merge([$chunk['file']], $chunk['css'] ?? [], $chunk['assets'] ?? []) as $file) {
                self::assertFileExists($build.'/'.$file, $key);
            }
            foreach (array_merge($chunk['imports'] ?? [], $chunk['dynamicImports'] ?? []) as $import) {
                self::assertArrayHasKey($import, $manifest, $key);
            }
        }
    }

    /** Mirrors ClientAssetsService::collectChunkGraph CSS collection. */
    private function collectStylesheets(array $manifest, string $chunkKey, array &$visited = []): array
    {
        if (isset($visited[$chunkKey])) {
            return [];
        }

        $visited[$chunkKey] = true;
        $chunk = $manifest[$chunkKey] ?? [];
        $stylesheets = $chunk['css'] ?? [];

        foreach ($chunk['imports'] ?? [] as $importKey) {
            $stylesheets = array_merge(
                $stylesheets,
                $this->collectStylesheets($manifest, $importKey, $visited)
            );
        }

        return array_values(array_unique($stylesheets));
    }
}

interface ClientAssetView
{
    public function registerCssFile(string $url, array $options, string $key): void;

    public function registerJs(string $js, int $position, string $key): void;

    public function registerJsFile(string $url, array $options, string $key): void;

    public function registerHtml(string $html, int $position, string $key): void;
}
