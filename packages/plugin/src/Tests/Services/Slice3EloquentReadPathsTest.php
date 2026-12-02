<?php

namespace Solspace\Freeform\Tests\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Fields\FavoritesProvider;
use Solspace\Freeform\Bundles\Fields\FieldProvider;
use Solspace\Freeform\Models\Eloquent\FavoriteFieldRepository;
use Solspace\Freeform\Models\Eloquent\FormGroupRepository;
use Solspace\Freeform\Models\Eloquent\NotificationWrapperRepository;
use Solspace\Freeform\Models\Eloquent\StatusRepository;
use Solspace\Freeform\Models\StatusModel;
use Solspace\Freeform\Services\FormGroupsService;
use Solspace\Freeform\Services\Notifications\NotificationWrappersService;
use Solspace\Freeform\Services\StatusesService;

/**
 * The services read from the Eloquent repositories when one is set (the seam),
 * and never touch the Yii query/record for those reads. Empty / null results prove the repository answered
 * without needing Yii's table schema to hydrate records.
 */
#[CoversClass(StatusesService::class)]
#[CoversClass(FormGroupsService::class)]
#[CoversClass(NotificationWrappersService::class)]
#[CoversClass(FavoritesProvider::class)]
#[CoversClass(FieldProvider::class)]
class Slice3EloquentReadPathsTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetStatusCaches();
    }

    protected function tearDown(): void
    {
        $this->resetStatusCaches();
    }

    public function testStatusesServiceReadsAllStatusesFromEloquentAndCachesThem(): void
    {
        $repository = $this->createMock(StatusRepository::class);
        $repository->expects(self::once())->method('allRows')->willReturn([
            ['id' => 1, 'name' => 'Pending', 'handle' => 'pending', 'color' => 'green', 'sortOrder' => 1],
            ['id' => 2, 'name' => 'Closed', 'handle' => 'closed', 'color' => null, 'sortOrder' => 2],
        ]);

        $service = $this->statusesService($repository);

        $statuses = $service->getAllStatuses();
        self::assertSame([1, 2], array_keys($statuses));
        self::assertContainsOnlyInstancesOf(StatusModel::class, $statuses);
        self::assertSame('pending', $statuses[1]->handle);
        self::assertSame(2, $statuses[2]->sortOrder);

        // Second call is served from the in-request cache — the mock allows a single repository hit.
        self::assertSame([1, 2], array_keys($service->getAllStatuses()));
        self::assertSame(['pending', 'closed'], array_column($service->getAllStatuses(false), 'handle'));
    }

    public function testStatusesServiceLooksUpByIdAndHandleViaEloquent(): void
    {
        $repository = $this->createMock(StatusRepository::class);
        $repository->expects(self::once())->method('findRowById')->with(5)->willReturn(
            ['id' => 5, 'name' => 'Open', 'handle' => 'open', 'color' => 'blue', 'sortOrder' => 0],
        );
        $repository->expects(self::once())->method('findRowByHandle')->with('missing')->willReturn(null);

        $service = $this->statusesService($repository);

        self::assertSame('open', $service->getStatusById(5)?->handle);
        self::assertSame('open', $service->getStatusById(5)?->handle, 'second lookup is cached');
        self::assertNull($service->getStatusByHandle('missing'));
        self::assertNull($service->getStatusByHandle('missing'), 'null results are cached too');
        self::assertNull($service->getStatusById(null));
    }

    public function testStatusesServiceReadsIdsAndNextSortOrderViaEloquent(): void
    {
        $repository = $this->createMock(StatusRepository::class);
        $repository->expects(self::once())->method('allIds')->willReturn([3, 1, 2]);
        $repository->expects(self::once())->method('maxSortOrder')->willReturn(7);

        $service = $this->statusesService($repository);

        self::assertSame([3, 1, 2], $service->getAllStatusIds());
        self::assertSame(7, $service->getNextSortOrder());
    }

    public function testFormGroupsServiceReadsGroupsFromEloquent(): void
    {
        $groups = [['id' => 1, 'siteId' => 2, 'label' => 'G', 'uid' => 'u', 'order' => 1, 'formIds' => [4, 5]]];

        $repository = $this->createMock(FormGroupRepository::class);
        $repository->expects(self::once())->method('groupsForSite')->with(2)->willReturn($groups);

        $service = new FormGroupsService();
        $service->setEloquentRepository($repository);

        self::assertSame($groups, $service->getAllFormGroupsBySiteId(2));
    }

    public function testNotificationWrappersServiceReadsFromEloquent(): void
    {
        $repository = $this->createMock(NotificationWrapperRepository::class);
        $repository->expects(self::once())->method('allRows')->willReturn([]);
        $repository->expects(self::once())->method('findRowById')->with(8)->willReturn(null);

        $service = new NotificationWrappersService();
        $service->setEloquentRepository($repository);

        self::assertSame([], $service->getAll());
        self::assertNull($service->getById(8));
    }

    public function testFavoritesProviderMapsRepositoryRows(): void
    {
        $repository = $this->createMock(FavoriteFieldRepository::class);
        $repository->expects(self::once())->method('allRows')->willReturn([
            ['id' => 3, 'uid' => 'u-3', 'label' => 'Mine', 'type' => 'Some\Unknown\Field', 'metadata' => '{"handle":"mine"}'],
        ]);

        $provider = new FavoritesProvider();
        $provider->setEloquentRepository($repository);

        $favorites = $provider->getFavoriteFields();

        self::assertCount(1, $favorites);
        self::assertSame(3, $favorites[0]['id']);
        self::assertSame('u-3', $favorites[0]['uid']);
        self::assertSame('Mine', $favorites[0]['label']);
        self::assertSame('Some\Unknown\Field', $favorites[0]['typeClass']);
        self::assertSame('mine', $favorites[0]['properties']->handle);
    }

    public function testFieldProviderCountsFavoritesViaEloquent(): void
    {
        $repository = $this->createMock(FavoriteFieldRepository::class);
        $repository->expects(self::once())->method('count')->willReturn(6);

        $provider = new FieldProvider($this->createMock(PropertyProvider::class));
        $provider->setFavoritesEloquentRepository($repository);

        self::assertSame(6, $provider->getFavoriteFieldCount());
    }

    private function statusesService(StatusRepository $repository): StatusesService
    {
        $service = (new \ReflectionClass(StatusesService::class))->newInstanceWithoutConstructor();
        $service->setEloquentRepository($repository);

        return $service;
    }

    private function resetStatusCaches(): void
    {
        $class = new \ReflectionClass(StatusesService::class);
        foreach (['statusCache' => [], 'statusByHandleCache' => [], 'allStatusesLoaded' => null] as $name => $value) {
            $class->getProperty($name)->setValue(null, $value);
        }
    }
}
