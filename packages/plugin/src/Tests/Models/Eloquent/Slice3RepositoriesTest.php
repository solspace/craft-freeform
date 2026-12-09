<?php

namespace Solspace\Freeform\Tests\Models\Eloquent;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Eloquent\FavoriteFieldRepository;
use Solspace\Freeform\Models\Eloquent\FormGroupRepository;
use Solspace\Freeform\Models\Eloquent\NotificationWrapperRepository;
use Solspace\Freeform\Models\Eloquent\StatusRepository;

/**
 * Pure row mapping — no Eloquent, runs on the Craft 5 vendor too.
 */
#[CoversClass(StatusRepository::class)]
#[CoversClass(FormGroupRepository::class)]
#[CoversClass(NotificationWrapperRepository::class)]
#[CoversClass(FavoriteFieldRepository::class)]
class Slice3RepositoriesTest extends TestCase
{
    public function testStatusRowMatchesTheFiveColumnLegacySelect(): void
    {
        $row = StatusRepository::toRow([
            'id' => '2', 'name' => 'Pending', 'handle' => 'pending', 'color' => null, 'sortOrder' => '3',
            'uid' => 'dropped', 'dateCreated' => '2026-01-01 00:00:00',
        ]);

        self::assertSame(['id', 'name', 'handle', 'color', 'sortOrder'], array_keys($row));
        self::assertSame(2, $row['id']);
        self::assertSame(3, $row['sortOrder']);
        self::assertNull($row['color']);
        self::assertSame(StatusRepository::ROW_COLUMNS, array_keys($row));
    }

    public function testStatusRowKeepsNullSortOrder(): void
    {
        self::assertNull(StatusRepository::toRow(['id' => 1, 'sortOrder' => null])['sortOrder']);
    }

    public function testFormGroupRowKeepsLegacyColumnOrderAndFormatsDates(): void
    {
        $row = FormGroupRepository::toRow([
            'id' => '5', 'siteId' => '1', 'label' => 'G', 'uid' => 'u', 'order' => '2',
            'dateCreated' => new \DateTimeImmutable('2026-03-04 05:06:07'), 'dateUpdated' => '2026-03-05 00:00:00',
            'extra' => 'x',
        ]);

        self::assertSame(['id', 'siteId', 'label', 'uid', 'order', 'dateCreated', 'dateUpdated'], array_keys($row));
        self::assertSame(5, $row['id']);
        self::assertSame(1, $row['siteId']);
        self::assertSame(2, $row['order']);
        self::assertSame('2026-03-04 05:06:07', $row['dateCreated']);
        self::assertSame('2026-03-05 00:00:00', $row['dateUpdated']);
    }

    public function testWrapperRow(): void
    {
        $row = NotificationWrapperRepository::toRow([
            'id' => '7', 'name' => 'W', 'handle' => 'w', 'description' => null, 'content' => '{{ content }}', 'uid' => 'u',
            'dropped' => 1,
        ]);

        self::assertSame(NotificationWrapperRepository::ROW_COLUMNS, array_keys($row));
        self::assertSame(7, $row['id']);
        self::assertNull($row['description']);
        self::assertSame('{{ content }}', $row['content']);
        self::assertArrayNotHasKey('dropped', $row);
    }

    public function testFavoriteRowCastsIdsAndKeepsMetadataAsJsonString(): void
    {
        $row = FavoriteFieldRepository::toRow([
            'id' => '3', 'userId' => null, 'label' => 'L', 'type' => 'T', 'metadata' => '{"a":1}', 'uid' => 'u',
        ]);

        self::assertSame(FavoriteFieldRepository::ROW_COLUMNS, array_keys($row));
        self::assertSame(3, $row['id']);
        self::assertNull($row['userId']);
        self::assertSame('{"a":1}', $row['metadata']);

        self::assertSame(9, FavoriteFieldRepository::toRow(['userId' => '9'])['userId']);
    }
}
