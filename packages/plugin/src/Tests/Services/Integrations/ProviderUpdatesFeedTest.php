<?php

namespace Solspace\Freeform\Tests\Services\Integrations;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Services\Integrations\ProviderUpdatesFeed;
use yii\caching\ArrayCache;
use yii\mutex\Mutex;

/**
 * @coversNothing
 */
class ProviderUpdatesFeedTest extends TestCase
{
    public function testCachesRecentUpdatesAndDropsRemoteLinks(): void
    {
        $history = [];
        $feed = $this->feed(new ArrayCache(), $history, $this->jsonResponse([
            $this->entry('earlier-update', '2026-11-18'),
            $this->entry('recent-update', '2026-12-03'),
        ]));

        $updates = $feed->getUpdates();
        self::assertSame(['recent-update', 'earlier-update'], array_column($updates, 'id'));
        self::assertSame('unaffected', $updates[0]['impact']);
        self::assertArrayNotHasKey('source', $updates[0]);
        self::assertSame($updates, $feed->getUpdates());
        self::assertCount(1, $history);
        self::assertSame('https://docs.solspace.com/feeds/craft-freeform-provider-updates.json', (string) $history[0]['request']->getUri());
        self::assertFalse($history[0]['options']['allow_redirects']);
        self::assertTrue($history[0]['options']['verify']);
        self::assertFalse($history[0]['request']->hasHeader('Cookie'));
        self::assertFalse($history[0]['request']->hasHeader('Authorization'));
    }

    public function testReturnsTheTenMostRecentUpdates(): void
    {
        $history = [];
        $entries = array_map(
            fn (int $day) => $this->entry("update-{$day}", \sprintf('2026-11-%02d', $day)),
            range(1, 12),
        );
        $feed = $this->feed(new ArrayCache(), $history, $this->jsonResponse($entries));

        self::assertSame(
            array_map(static fn (int $day) => "update-{$day}", range(12, 3)),
            array_column($feed->getUpdates(), 'id'),
        );
    }

    public function testKeepsTheLastValidSnapshotAndBacksOffAfterFailure(): void
    {
        $cache = new ArrayCache();
        $history = [];
        $valid = $this->jsonResponse([$this->entry('cached-update', '2026-12-03')]);
        $invalid = $this->jsonResponse([['impact' => 'maybe'] + $this->entry('invalid-update', '2026-12-03')]);
        $feed = $this->feed($cache, $history, $valid, $invalid);

        $updates = $feed->getUpdates();
        $cached = $cache->get('freeform-provider-updates-v1');
        $cached['refreshAfter'] = 0;
        $cache->set('freeform-provider-updates-v1', $cached);

        self::assertSame($updates, $feed->getUpdates());
        self::assertSame($updates, $feed->getUpdates());
        self::assertCount(2, $history);
    }

    public function testRejectsRedirectsAndOversizedBodies(): void
    {
        $history = [];
        $feed = $this->feed(new ArrayCache(), $history, new Response(302, ['Location' => 'https://untrusted.test/']));
        self::assertNull($feed->getUpdates());
        self::assertCount(1, $history);

        $history = [];
        $large = new Response(200, ['Content-Type' => 'application/json'], str_repeat(' ', 65537));
        $feed = $this->feed(new ArrayCache(), $history, $large);
        self::assertNull($feed->getUpdates());
    }

    private function feed(ArrayCache $cache, array &$history, Response ...$responses): ProviderUpdatesFeed
    {
        $mutex = $this->createMock(Mutex::class);
        $mutex->method('acquire')->willReturn(true);
        $handler = HandlerStack::create(new MockHandler($responses));
        $handler->push(Middleware::history($history));

        return new ProviderUpdatesFeed($cache, $mutex, new Client(['handler' => $handler]));
    }

    private function jsonResponse(array $updates): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'version' => 1,
            'updates' => $updates,
        ], \JSON_THROW_ON_ERROR));
    }

    private function entry(string $id, string $date): array
    {
        return [
            'id' => $id,
            'date' => $date,
            'provider' => 'Provider',
            'title' => 'Provider update',
            'impact' => 'unaffected',
            'summary' => 'No action needed.',
            'source' => 'javascript:alert(1)',
        ];
    }
}
