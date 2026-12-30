<?php

namespace Solspace\Freeform\Tests\Services\Integrations;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Bundles\Rules\Types\IntegrationRuleValidator;
use Solspace\Freeform\Events\Integrations\RegisterIntegrationTypesEvent;
use Solspace\Freeform\Integrations\AI\ReferenceAiIntegrationInterface;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use yii\base\Event;
use yii\di\Container;

#[CoversClass(IntegrationsService::class)]
class IntegrationsServiceTest extends TestCase
{
    private IntegrationsService $service;

    protected function setUp(): void
    {
        $this->service = (new \ReflectionClass(IntegrationsService::class))->newInstanceWithoutConstructor();
    }

    public function testProviderVersionsAreSortedOldestFirst(): void
    {
        $definitions = [
            'pipedrive-v10' => new Type('Pipedrive', Type::TYPE_CRM, 'v10'),
            'pipedrive-v2' => new Type('Pipedrive', Type::TYPE_CRM, 'v2'),
            'mailer-new' => new Type('Mailer', Type::TYPE_EMAIL_MARKETING, '2026-09-17'),
            'pipedrive-v1' => new Type('Pipedrive', Type::TYPE_CRM, 'v1'),
            'mailer-old' => new Type('Mailer', Type::TYPE_EMAIL_MARKETING, '2026-07-15'),
            'mailer-unversioned' => new Type('Mailer', Type::TYPE_EMAIL_MARKETING),
        ];
        $provider = $this->createStub(IntegrationTypeProvider::class);
        $provider->method('getTypeDefinition')->willReturnCallback(static fn (string $class) => $definitions[$class]);
        $service = new IntegrationsService(
            [],
            $this->createStub(IntegrationClientProvider::class),
            $provider,
            $this->createStub(IntegrationLoggerProvider::class),
            $this->createStub(PropertyProvider::class),
            $this->createStub(IntegrationRuleValidator::class),
        );
        $register = static function (RegisterIntegrationTypesEvent $event) use ($definitions): void {
            foreach (array_keys($definitions) as $class) {
                $event->addType($class);
            }
        };

        $originalContainer = \Craft::$container;
        \Craft::$container = new Container();
        \Craft::$container->setSingleton(IntegrationTypeProvider::class, $provider);
        Event::on(IntegrationsService::class, IntegrationsService::EVENT_REGISTER_INTEGRATION_TYPES, $register);

        try {
            self::assertSame(
                ['Mailer', 'Mailer 2026-07-15', 'Mailer 2026-09-17', 'Pipedrive v1', 'Pipedrive v2', 'Pipedrive v10'],
                array_map(static fn (Type $type) => $type->getNameWithVersion(), $service->getAllIntegrationTypes()),
            );
        } finally {
            Event::off(IntegrationsService::class, IntegrationsService::EVENT_REGISTER_INTEGRATION_TYPES, $register);
            \Craft::$container = $originalContainer;
        }
    }

    public function testFormOverridesDoesNotLeakIntoOtherForms(): void
    {
        $shared = $this->createModel(2, true, ['version' => 'v3']);

        $disabledForForm = [
            2 => (object) [
                'id' => 10,
                'uid' => 'a',
                'enabled' => false,
                'metadata' => '{}',
            ],
        ];

        $result = $this->service->applyFormOverrides([$shared], $disabledForForm);

        self::assertNotSame($shared, $result[0]);
        self::assertFalse($result[0]->enabled);
        self::assertTrue($shared->enabled);
        self::assertSame(['version' => 'v3'], $shared->metadata);
        self::assertNull($shared->instanceId);
        self::assertNull($shared->instanceUid);
    }

    public function testFormOverridesIsIndependentAcrossAllFormCalls(): void
    {
        $shared = $this->createModel(2, true, []);

        $disabledForForm = [
            2 => (object) [
                'id' => 10,
                'uid' => 'a',
                'enabled' => false,
                'metadata' => '{}',
            ],
        ];

        $enabledForForm = [
            2 => (object) [
                'id' => 11,
                'uid' => 'b',
                'enabled' => true,
                'metadata' => '{}',
            ],
        ];

        $disabledResult = $this->service->applyFormOverrides([$shared], $disabledForForm);
        $enabledResult = $this->service->applyFormOverrides([$shared], $enabledForForm);

        self::assertFalse($disabledResult[0]->enabled);
        self::assertTrue($enabledResult[0]->enabled);
    }

    public function testPostForwardingApprovalIsBoundToTheSavedFormAndIntegration(): void
    {
        $setting = PostForwarding::ADVANCED_DESTINATIONS;
        $shared = $this->createModel(2, true, ['enabledByDefault' => true, $setting => true]);
        $shared->class = PostForwarding::class;
        $override = (object) ['id' => 4, 'uid' => 'c', 'enabled' => true, 'metadata' => json_encode([$setting => true])];

        self::assertTrue($this->service->applyFormOverrides([$shared], [], 2)[0]->metadata[$setting]);
        self::assertFalse($this->service->applyFormOverrides([$shared], [2 => $override])[0]->metadata[$setting]);
        self::assertFalse($this->service->applyFormOverrides([$shared], [2 => $override], 3)[0]->metadata[$setting]);
    }

    public function testAiOptionsOnlyIncludeEnabledAiIntegrations(): void
    {
        $enabled = $this->createMock(ReferenceAiIntegrationInterface::class);
        $enabled->method('isEnabled')->willReturn(true);
        $enabled->method('getModel')->willReturn('form-generation-model');
        $enabled->method('getReferenceMimeTypes')->willReturn(['application/pdf']);
        $disabled = $this->createMock(ReferenceAiIntegrationInterface::class);
        $disabled->method('isEnabled')->willReturn(false);
        $disabled->expects(self::never())->method('getModel');
        $models = [];
        foreach ([$enabled, $disabled] as $index => $integration) {
            $model = $this->createMock(IntegrationModel::class);
            $model->class = $integration::class;
            $model->id = $index + 1;
            $model->uid = 'integration-'.$index;
            $model->name = 'AI '.$index;
            $model->handle = 'ai'.$index;
            $model->method('getIntegrationObject')->willReturn($integration);
            $models[] = $model;
        }
        $other = $this->createMock(IntegrationModel::class);
        $other->class = \stdClass::class;
        $other->expects(self::never())->method('getIntegrationObject');
        $models[] = $other;
        $service = $this->getMockBuilder(IntegrationsService::class)->disableOriginalConstructor()->onlyMethods(['getAllIntegrations'])->getMock();
        $service->method('getAllIntegrations')->willReturn($models);
        self::assertSame([[
            'id' => 1, 'uid' => 'integration-0', 'name' => 'AI 0', 'handle' => 'ai0',
            'model' => 'form-generation-model', 'referenceMimeTypes' => ['application/pdf'],
        ]], $service->getEnabledAiIntegrationOptions());
    }

    private function createModel(int $id, bool $enabled, array $metadata): IntegrationModel
    {
        $model = new IntegrationModel();
        $model->id = $id;
        $model->enabled = $enabled;
        $model->metadata = $metadata;

        return $model;
    }
}
