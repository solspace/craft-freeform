<?php

namespace Solspace\Freeform\Tests\Services;

use Illuminate\Database\Query\Builder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Models\Eloquent\FormRepository;
use Solspace\Freeform\Services\FormsService;

/**
 * FormsService reads rows from the Eloquent repository when one is set,
 * and falls back to Illuminate getFormQuery on failure or for site-scoped lookups.
 *
 * Rows use an unregistered form type so no Form is built — a `null` result proves the row was consumed
 * (and Eloquent, not the fallback query, supplied it) without needing a full Form/Settings graph.
 */
#[CoversClass(FormsService::class)]
class FormsServiceEloquentTest extends TestCase
{
    private const ROW = [
        'id' => 7,
        'uid' => 'uid-7',
        'type' => 'Not\A\Real\FormType',
        'name' => 'Contact',
        'handle' => 'contact',
        'metadata' => '{}',
    ];

    public function testGetFormByIdReadsFromEloquentRepositoryWithoutTouchingYii(): void
    {
        $repository = $this->createMock(FormRepository::class);
        $repository->expects(self::once())->method('findRowById')->with(7)->willReturn(self::ROW);

        $service = $this->service(fallbackQueryExpected: false);
        $service->setEloquentFormRepository($repository);

        self::assertNull($service->getFormById(7));
    }

    public function testGetFormByHandleReadsFromEloquentRepository(): void
    {
        $repository = $this->createMock(FormRepository::class);
        $repository->expects(self::once())->method('findRowByHandle')->with('contact')->willReturn(self::ROW);

        $service = $this->service(fallbackQueryExpected: false);
        $service->setEloquentFormRepository($repository);

        self::assertNull($service->getFormByHandle('contact'));
    }

    public function testGetAllFormsReadsFromEloquentRepository(): void
    {
        $repository = $this->createMock(FormRepository::class);
        $repository->expects(self::once())->method('allRows')->with(false)->willReturn([self::ROW]);

        $service = $this->service(fallbackQueryExpected: false);
        $service->setEloquentFormRepository($repository);

        self::assertSame([], $service->getAllForms());
    }

    public function testGetAllNonArchivedFormsAsksRepositoryToExcludeArchived(): void
    {
        $repository = $this->createMock(FormRepository::class);
        $repository->expects(self::once())->method('allRows')->with(true)->willReturn([]);

        $service = $this->service(fallbackQueryExpected: false);
        $service->setEloquentFormRepository($repository);

        self::assertSame([], $service->getAllNonArchivedForms());
    }

    public function testFallsBackToYiiWhenEloquentThrows(): void
    {
        $repository = $this->createMock(FormRepository::class);
        $repository->expects(self::once())->method('findRowById')->willThrowException(new \RuntimeException('no table'));

        $service = $this->service(fallbackQueryExpected: true);
        $service->setEloquentFormRepository($repository);

        self::assertNull($service->getFormById(7));

        // After a failure Eloquent stays off for the rest of the request (repository not asked again).
        self::assertNull($service->getFormById(8));
    }

    public function testSiteScopedLookupsStayOnFallbackQuery(): void
    {
        $repository = $this->createMock(FormRepository::class);
        $repository->expects(self::never())->method('findRowById');

        $service = $this->service(fallbackQueryExpected: true);
        $service->setEloquentFormRepository($repository);

        self::assertNull($service->getFormById(7, 'default'));
    }

    public function testWithoutRepositoryTheFallbackQueryIsUsed(): void
    {
        // No flag + (on Craft 5) no Eloquent: the Illuminate fallback path must be used.
        $service = $this->service(fallbackQueryExpected: !FormRepository::isAvailable());
        $service->setEloquentFormRepository(null);

        if (FormRepository::isAvailable()) {
            self::markTestSkipped('Eloquent flag is enabled in this environment.');
        }

        self::assertNull($service->getFormById(7));
    }

    private function service(bool $fallbackQueryExpected): FormsService
    {
        $query = $this->createMock(Builder::class);
        $query->method('where')->willReturnSelf();
        $query->method('orderBy')->willReturnSelf();
        $query->method('addSelect')->willReturnSelf();
        $query->method('leftJoin')->willReturnSelf();
        $query->method('first')->willReturn(null);
        $query->method('get')->willReturn(collect());

        $service = $this->getMockBuilder(FormsService::class)
            ->setConstructorArgs([
                $this->createMock(PropertyProvider::class),
                $this->createMock(TranslationProvider::class),
                null,
            ])
            ->onlyMethods(['getFormQuery'])
            ->getMock()
        ;

        $service
            ->expects($fallbackQueryExpected ? self::atLeastOnce() : self::never())
            ->method('getFormQuery')
            ->willReturn($query)
        ;

        return $service;
    }
}
