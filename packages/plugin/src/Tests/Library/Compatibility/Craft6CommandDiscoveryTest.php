<?php

namespace Solspace\Freeform\Tests\Library\Compatibility;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Compatibility\FreeformServiceMap;
use Solspace\Freeform\Library\Compatibility\YiiComponentPluginTrait;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversNothing]
class Craft6CommandDiscoveryTest extends TestCase
{
    use UsesCraft6Container;

    public function testSoftSetComponentsPinsLaravelServicesWithoutYiiModule(): void
    {
        $plugin = new class {
            use YiiComponentPluginTrait;

            public string $handle = 'freeform';
            public string $controllerNamespace = 'Solspace\Freeform\Http\Controllers';
            public array $controllerMap = [];

            public function register(): void
            {
                $this->registerFreeformYiiApplicationModule();
                $this->setComponents(FreeformServiceMap::components());
            }
        };
        $plugin->register();

        self::assertInstanceOf(FormsService::class, $plugin->forms);
        self::assertTrue(isset($plugin->forms));
        self::assertTrue(app()->bound(FormsService::class));
        // Yii module must not be registered for Freeform.
        self::assertNull(\Craft::$app && method_exists(\Craft::$app, 'getModule') ? \Craft::$app->getModule('freeform', false) : null);
    }
}
