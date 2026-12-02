<?php

namespace Solspace\Freeform\Tests\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Fields\FieldProvider;
use Solspace\Freeform\Models\Eloquent\FormFieldRepository;
use Solspace\Freeform\Models\Eloquent\IntegrationRepository;
use Solspace\Freeform\Models\Eloquent\NotificationTemplateRepository;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\Notifications\NotificationDatabaseService;

/**
 * The services read from the Eloquent repositories when one is set (the seam),
 * and never touch the Yii query/record for those reads. Empty / null results prove the repository answered
 * without needing Yii's table schema to hydrate records.
 */
#[CoversClass(NotificationDatabaseService::class)]
#[CoversClass(IntegrationsService::class)]
#[CoversClass(FieldProvider::class)]
class Slice2EloquentReadPathsTest extends TestCase
{
    public function testNotificationDatabaseServiceReadsGlobalTemplatesFromEloquent(): void
    {
        $repository = $this->createMock(NotificationTemplateRepository::class);
        $repository->expects(self::once())->method('globalRows')->willReturn([]);

        $service = new NotificationDatabaseService();
        $service->setEloquentRepository($repository);

        self::assertSame([], $service->getAll());
    }

    public function testNotificationDatabaseServiceReadsFormSpecificTemplatesFromEloquent(): void
    {
        $repository = $this->createMock(NotificationTemplateRepository::class);
        $repository->expects(self::once())->method('formSpecificRows')->willReturn([]);

        $service = new NotificationDatabaseService();
        $service->setEloquentRepository($repository);

        self::assertSame([], $service->getAllFormSpecific());
    }

    public function testNotificationDatabaseServiceLooksUpByIdAndHandleViaEloquent(): void
    {
        $repository = $this->createMock(NotificationTemplateRepository::class);
        $repository->expects(self::once())->method('findRowById')->with(5)->willReturn(null);
        $repository->expects(self::once())->method('findRowByHandle')->with('welcome')->willReturn(null);

        $service = new NotificationDatabaseService();
        $service->setEloquentRepository($repository);

        self::assertNull($service->getById('5'));
        self::assertNull($service->getById('welcome'));
    }

    public function testIntegrationsServiceUsesEloquentForRowsInstalledClassesAndEnabledTypes(): void
    {
        $repository = $this->createMock(IntegrationRepository::class);
        $repository->expects(self::once())->method('allRows')->willReturn([]);
        $repository->expects(self::once())->method('installedClasses')->willReturn(['A\Installed']);
        $repository->expects(self::once())->method('enabledTypes')->willReturn(['ai']);

        $service = $this->integrationsService();
        $service->setEloquentRepository($repository);

        self::assertSame([], $service->fetchAllRows());
        self::assertTrue($service->isIntegrationInstalled('A\Installed'));
        self::assertFalse($service->isIntegrationInstalled('B\Missing'));
        self::assertTrue($service->isIntegrationTypeEnabled('ai'));
        self::assertFalse($service->isIntegrationTypeEnabled('crm'));
    }

    public function testIntegrationsServiceFallsBackToYiiWhenEloquentThrows(): void
    {
        $repository = $this->createMock(IntegrationRepository::class);
        $repository->expects(self::once())->method('allRows')->willThrowException(new \RuntimeException('no table'));

        $service = $this->getMockBuilder(IntegrationsService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['integrationRows'])
            ->getMock()
        ;
        $service->expects(self::once())->method('integrationRows')->willReturn([['id' => 1]]);
        $service->setEloquentRepository($repository);

        self::assertSame([['id' => 1]], $service->fetchAllRows());
    }

    public function testFieldProviderCountsFieldsViaEloquent(): void
    {
        $repository = $this->createMock(FormFieldRepository::class);
        $repository->expects(self::once())->method('count')->willReturn(42);

        $provider = new FieldProvider($this->createMock(PropertyProvider::class));
        $provider->setEloquentRepository($repository);

        self::assertSame(42, $provider->getAllFieldCount());
    }

    private function integrationsService(): IntegrationsService
    {
        return (new \ReflectionClass(IntegrationsService::class))->newInstanceWithoutConstructor();
    }
}
