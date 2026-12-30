<?php

namespace Solspace\Freeform\Tests\Migrations;

use craft\helpers\ProjectConfig as ProjectConfigHelper;
use craft\services\ProjectConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\DataObjects\Form\Defaults\Defaults;
use Solspace\Freeform\migrations\m261226_130000_RenameHtmlBlockTwigSetting;
use yii\di\Container;

#[CoversClass(m261226_130000_RenameHtmlBlockTwigSetting::class)]
#[CoversClass(Defaults::class)]
class RenameHtmlBlockTwigSettingTest extends TestCase
{
    private ?Container $previousContainer;

    protected function setUp(): void
    {
        $this->previousContainer = \Craft::$container;
        \Craft::$container = new class extends Container {
            public function get($class, $params = [], $config = []): object
            {
                return new \stdClass();
            }
        };
    }

    protected function tearDown(): void
    {
        \Craft::$container = $this->previousContainer;
    }

    #[TestWith([false, true])]
    #[TestWith([true, true])]
    #[TestWith([false, false])]
    #[TestWith([true, false])]
    public function testMigrationPreservesBothModesAndLeavesAdjacentSettingsAlone(bool $isolated, bool $packed): void
    {
        $path = 'plugins.freeform.settings.defaults';
        $original = ['twigInHtml' => false, 'twigIsolation' => $isolated, 'props' => ['html' => ['formData' => true]]];
        $renamed = ['twigInHtml' => false, 'props' => $original['props'], 'allowAdvancedHtmlBlockTwig' => !$isolated];

        $config = $this->createMock(ProjectConfig::class);
        $config->method('get')->with($path)->willReturnOnConsecutiveCalls(
            $packed ? ProjectConfigHelper::packAssociativeArray($original) : $original,
            $packed ? ProjectConfigHelper::packAssociativeArray($renamed) : $renamed,
        );
        $config->expects(self::once())->method('set')->with(
            $path,
            $packed ? ProjectConfigHelper::packAssociativeArray($renamed) : $renamed,
            'Rename the Freeform HTML block Twig setting.',
        )->willReturn(true);

        $this->migrate($config, 2);

        self::assertSame(!$isolated, (new Defaults($renamed))->allowAdvancedHtmlBlockTwig);
        self::assertSame(!$isolated, (new Defaults($original))->allowAdvancedHtmlBlockTwig);
        self::assertFalse((new Defaults($renamed))->twigInHtml);
        self::assertArrayNotHasKey('twigIsolation', (new Defaults($original))->jsonSerialize());
    }

    #[TestWith([true, false])]
    #[TestWith([false, true])]
    public function testReadOnlyAndIncomingProjectConfigAreLeftIntact(bool $readOnly, bool $applying): void
    {
        $config = $this->createMock(ProjectConfig::class);
        $config->readOnly = $readOnly;
        $config->method('getIsApplyingExternalChanges')->willReturn($applying);
        $config->expects(self::never())->method('get');
        $config->expects(self::never())->method('set');

        $this->migrate($config);
    }

    public function testDefaultIsIsolatedAndTheCanonicalKeyTakesPrecedence(): void
    {
        self::assertFalse((new Defaults())->allowAdvancedHtmlBlockTwig);
        self::assertFalse((new Defaults(['allowAdvancedHtmlBlockTwig' => false, 'twigIsolation' => false]))->allowAdvancedHtmlBlockTwig);
        self::assertTrue((new Defaults(['allowAdvancedHtmlBlockTwig' => true, 'twigIsolation' => true]))->allowAdvancedHtmlBlockTwig);
    }

    private function migrate(ProjectConfig $config, int $times = 1): void
    {
        $previousApp = \Craft::$app;
        \Craft::$app = new class($config) {
            public function __construct(private ProjectConfig $config) {}

            public function getProjectConfig(): ProjectConfig
            {
                return $this->config;
            }
        };

        try {
            $migration = (new \ReflectionClass(m261226_130000_RenameHtmlBlockTwigSetting::class))->newInstanceWithoutConstructor();
            for ($attempt = 0; $attempt < $times; ++$attempt) {
                self::assertTrue($migration->safeUp());
            }
        } finally {
            \Craft::$app = $previousApp;
        }
    }
}
