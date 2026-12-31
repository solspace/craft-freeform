<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\DatabaseSupportSchedule;

#[CoversNothing]
final class DatabaseSupportScheduleTest extends TestCase
{
    #[DataProvider('branches')]
    public function testUsesTheReleaseBranchAndPublishedEndDate(string $engine, string $version, string $branch): void
    {
        $schedule = $this->schedule(new Repository(new ArrayStore()), self::response($engine, $branch, '2030-01-01'));

        self::assertFalse($schedule->isEndOfLife($engine, $version, '2029-12-31'));
        self::assertTrue($schedule->isEndOfLife($engine, $version, '2030-01-01'));
        self::assertNull($schedule->isEndOfLife($engine, '99.0.1', '2030-01-01'));
    }

    public static function branches(): iterable
    {
        yield 'MySQL' => ['mysql', '8.4.16', '8.4'];

        yield 'MariaDB' => ['mariadb', '10.11.20', '10.11'];

        yield 'PostgreSQL' => ['postgresql', '17.8', '17'];

        yield 'older PostgreSQL' => ['postgresql', '9.6.24', '9.6'];
    }

    public function testRecognizesAnActiveBranchWithNoAnnouncedEndDate(): void
    {
        $schedule = $this->schedule(new Repository(new ArrayStore()), self::response('mysql', '26.10', null));

        self::assertFalse($schedule->isEndOfLife('mysql', '26.10.0', '2026-12-27'));
    }

    public function testKeepsTheLastValidScheduleAfterAFailedRefresh(): void
    {
        $cache = new Repository(new ArrayStore());
        $schedule = $this->schedule(
            $cache,
            self::response('mariadb', '10.6', '2026-07-06'),
            self::response('mariadb', '10.6', '2026-02-31'),
        );

        self::assertFalse($schedule->isEndOfLife('mariadb', '10.6.23', '2026-07-05'));
        $cache->forget('freeform-db-support-v1-mariadb-refresh');
        self::assertTrue($schedule->isEndOfLife('mariadb', '10.6.23', '2026-07-06'));
    }

    public function testUnknownStatusWithoutAValidResponse(): void
    {
        $schedule = $this->schedule(new Repository(new ArrayStore()), new Response(503));

        self::assertNull($schedule->isEndOfLife('mysql', '8.0.42', '2026-07-06'));
        self::assertNull($schedule->isEndOfLife('mysql', '8.4.16', '2026-07-06'));
    }

    private function schedule(Repository $cache, Response ...$responses): DatabaseSupportSchedule
    {
        return new DatabaseSupportSchedule($cache, new Client(['handler' => HandlerStack::create(new MockHandler($responses))]));
    }

    private static function response(string $engine, string $branch, ?string $date): Response
    {
        return new Response(200, [], json_encode(['result' => [
            'name' => $engine,
            'releases' => [['name' => $branch, 'isEol' => false, 'eolFrom' => $date]],
        ]], \JSON_THROW_ON_ERROR));
    }
}
