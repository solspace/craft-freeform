<?php

namespace Solspace\Freeform\Tests\Services;

use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\View\Enums\Position;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(RenderTagEvent::class)]
class FormAssetRenderingTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith(['footer'])]
    #[TestWith(['form'])]
    #[TestWith(['manual'])]
    public function testAssetsUseExternalFilesAndRespectPlacement(string $location): void
    {
        $cache = new \ReflectionProperty(RenderTagEvent::class, 'addedScriptCache');
        $previousCache = $cache->getValue();
        $cache->setValue(null, []);

        $tmpDir = sys_get_temp_dir().'/ff_asset_test_'.bin2hex(random_bytes(4));
        $publicDir = $tmpDir.'/public';
        mkdir($publicDir, 0775, true);
        $scriptFile = $tmpDir.'/freeform-external-script.js';
        $styleFile = $tmpDir.'/freeform-external-style.css';
        file_put_contents($scriptFile, '// js');
        file_put_contents($styleFile, '/* css */');
        app()->instance('path.public', $publicDir);

        $settings = new Settings(['scriptInsertLocation' => $location, 'scriptInsertType' => 'inline']);
        $provider = $this->createStub(SettingsService::class);
        $provider->method('getSettingsModel')->willReturn($settings);
        $provider->method('isManualScripts')->willReturn('manual' === $location);
        $form = $this->createStub(Form::class);
        $form->method('isPreview')->willReturn(false);
        $event = $this->getMockBuilder(RenderTagEvent::class)->setConstructorArgs([$form])->onlyMethods(['getSettingsService'])->getMock();
        $event->method('getSettingsService')->willReturn($provider);

        $stack = new class {
            public array $scripts = [];
            public array $styles = [];

            public function jsFile(string $url, array $options = []): void
            {
                $this->scripts[] = [$url, $options];
            }

            public function cssFile(string $url, array $options = []): void
            {
                $this->styles[] = [$url, $options];
            }
        };
        HtmlStack::swap($stack);

        try {
            $event->addScript($scriptFile, ['defer' => true]);
            $event->addScript($scriptFile, ['defer' => true]);
            $event->addStylesheet($styleFile);

            if ('footer' === $location) {
                self::assertCount(1, $stack->scripts);
                self::assertStringEndsWith('/freeform-external-script.js', $stack->scripts[0][0]);
                self::assertSame(['defer' => true, 'position' => Position::BodyEnd->value], $stack->scripts[0][1]);
                self::assertCount(1, $stack->styles);
                self::assertStringEndsWith('/freeform-external-style.css', $stack->styles[0][0]);
                self::assertSame('', $event->getChunksAsString());
            } elseif ('form' === $location) {
                self::assertStringContainsString('/freeform-external-script.js"', $event->getChunksAsString());
                self::assertStringContainsString('/freeform-external-style.css"', $event->getChunksAsString());
                self::assertStringContainsString('defer', $event->getChunksAsString());
                self::assertSame(1, substr_count($event->getChunksAsString(), '<script'));
                self::assertSame([], $stack->scripts);
                self::assertSame([], $stack->styles);
            } else {
                self::assertSame('', $event->getChunksAsString());
                self::assertSame([], $event->getScripts());
                self::assertSame([], $event->getStyles());
                self::assertSame([], $stack->scripts);
                self::assertSame([], $stack->styles);
            }
        } finally {
            HtmlStack::clearResolvedInstances();
            $cache->setValue(null, $previousCache);
            $this->removeDirectory($tmpDir);
        }
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
