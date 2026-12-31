<?php

namespace Solspace\Freeform\Tests\Services;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(FormsService::class)]
class ResolvedFormsOrderTest extends TestCase
{
    use UsesCraft6Container;

    private FormsService $service;

    protected function setUp(): void
    {
        DB::statement('CREATE TABLE freeform_forms (
            id INTEGER PRIMARY KEY, uid TEXT, type TEXT, name TEXT, handle TEXT,
            "order" INTEGER, metadata TEXT, spamBlockCount INTEGER,
            returnUrlAllowedOrigins TEXT, legacyReturnUrlSource TEXT,
            allowAdvancedReturnUrlTwig INTEGER, allowAdvancedSaveRedirectTwig INTEGER,
            advancedPostForwardingIntegrationId INTEGER, advancedPostForwardingUrlHash TEXT,
            createdByUserId INTEGER, dateCreated TEXT, updatedByUserId INTEGER,
            dateUpdated TEXT, dateArchived TEXT
        )');
        DB::statement('CREATE TABLE sites (id INTEGER PRIMARY KEY, uid TEXT, handle TEXT, name TEXT, sortOrder INTEGER)');
        DB::statement('CREATE TABLE freeform_forms_sites (id INTEGER PRIMARY KEY, formId INTEGER, siteId INTEGER)');
        DB::enableQueryLog();
        $this->service = (new \ReflectionClass(FormsService::class))->newInstanceWithoutConstructor();
    }

    #[DataProvider('invalidOrders')]
    public function testRejectsExpressionsAndUnknownColumnsBeforeQuerying(mixed $orderBy): void
    {
        DB::flushQueryLog();

        try {
            $this->service->getResolvedForms(['orderBy' => $orderBy]);
            self::fail('Expected InvalidArgumentException.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('Invalid form orderBy property.', $exception->getMessage());
            self::assertSame([], DB::getQueryLog());
        }
    }

    public static function invalidOrders(): array
    {
        return [
            ['(CASE WHEN (SELECT COUNT(*) FROM users WHERE admin=1) > 0 THEN forms.id ELSE -forms.id END)'],
            ['(CASE WHEN (SELECT COUNT(*) FROM users WHERE admin=1) > 999999 THEN forms.id ELSE -forms.id END)'],
            ['(SELECT 1)'],
            ['RAND()'],
            ['forms.id DESC'],
            ['forms.id, forms.name'],
            ['forms.id; SELECT 1'],
            ['forms.id -- comment'],
            ['forms.id/*comment*/'],
            ['forms.name COLLATE utf8mb4_bin'],
            ['users.password'],
            ['sites.unknown'],
            ['unknown'],
            [''],
            [['forms.id']],
            [42],
        ];
    }

    #[DataProvider('validOrders')]
    public function testBuildsSupportedOrdering(array $arguments, string $column, int $direction): void
    {
        DB::flushQueryLog();
        self::assertSame([], $this->service->getResolvedForms($arguments));

        $queries = array_values(array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], ' as "forms"')));
        self::assertCount(1, $queries);
        [$tableAlias, $colName] = explode('.', $column, 2);
        $dirSql = \SORT_DESC === $direction ? 'DESC' : 'ASC';
        self::assertStringEndsWith(
            "ORDER BY \"{$tableAlias}\".\"{$colName}\" {$dirSql}, \"forms\".\"name\" ASC",
            str_replace([' order by ', ' asc', ' desc'], [' ORDER BY ', ' ASC', ' DESC'], $queries[0]['query']),
        );
    }

    public static function validOrders(): iterable
    {
        yield [[], 'forms.order', \SORT_ASC];

        yield [['orderBy' => null], 'forms.order', \SORT_ASC];
        foreach (['id', 'uid', 'type', 'name', 'handle', 'order', 'metadata', 'spamBlockCount', 'createdByUserId', 'dateCreated', 'updatedByUserId', 'dateUpdated', 'dateArchived'] as $column) {
            yield [['orderBy' => $column], 'forms.'.$column, \SORT_ASC];

            yield [['orderBy' => 'forms.'.$column, 'sort' => 'DESC'], 'forms.'.$column, \SORT_DESC];
        }
        foreach (['id', 'uid', 'handle', 'name', 'sortOrder'] as $column) {
            yield [['orderBy' => 'sites.'.$column, 'sort' => 'desc'], 'sites.'.$column, \SORT_DESC];
        }

        yield [['orderBy' => 'id', 'sort' => 'desc; SELECT 1'], 'forms.id', \SORT_ASC];
    }
}
