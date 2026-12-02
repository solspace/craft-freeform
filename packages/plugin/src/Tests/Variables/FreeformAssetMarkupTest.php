<?php

namespace Solspace\Freeform\Tests\Variables;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Solspace\Freeform\Variables\FreeformVariable;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Markup;

#[CoversClass(FreeformVariable::class)]
class FreeformAssetMarkupTest extends TestCase
{
    use UsesCraft6Container;

    private string $tempPublicDir;

    protected function setUp(): void
    {
        $this->tempPublicDir = sys_get_temp_dir().'/ff_var_asset_'.bin2hex(random_bytes(4));
        mkdir($this->tempPublicDir, 0775, true);
        app()->instance('path.public', $this->tempPublicDir);
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->tempPublicDir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->tempPublicDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($this->tempPublicDir);
    }

    #[TestWith(['loadFreeformPlugin'])]
    #[TestWith(['loadFreeformPluginJs'])]
    #[TestWith(['loadFreeformPluginCss'])]
    public function testAssetLoadersReturnUnescapedTwigMarkup(string $method): void
    {
        $settings = $this->createMock(SettingsService::class);
        $settings->method('getPluginJsPath')->willReturn('js/scripts/front-end/plugin/freeform.js');
        $settings->method('getPluginCssPath')->willReturn('css/front-end/plugin/freeform.css');
        $variable = $this->getMockBuilder(FreeformVariable::class)->onlyMethods(['getSettingsService'])->getMock();
        $variable->method('getSettingsService')->willReturn($settings);

        $markup = $variable->{$method}();
        self::assertInstanceOf(Markup::class, $markup);
        if ('loadFreeformPluginCss' !== $method) {
            self::assertStringContainsString('/freeform.js"', (string) $markup);
            self::assertStringContainsString('<script type="text/javascript" src="', (string) $markup);
        }
        if ('loadFreeformPluginJs' !== $method) {
            self::assertStringContainsString('/freeform.css"', (string) $markup);
            self::assertStringContainsString('<link rel="stylesheet" href="', (string) $markup);
        }

        $twig = new Environment(new ArrayLoader(['assets' => '{{ assets }}']), ['autoescape' => 'html']);
        self::assertSame((string) $markup, $twig->render('assets', ['assets' => $markup]));
    }
}
