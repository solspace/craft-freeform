<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\PhpCriticalUpdate;

/**
 * @coversNothing
 */
final class PhpCriticalUpdateTest extends TestCase
{
    public function testRecommendsOnlyCriticalFixesForLoadedComponentsAndTheSameBranch(): void
    {
        $check = $this->check(
            $this->advisory('critical', 'ext-opcache', '>= 8.4.0, < 8.4.29', '8.4.29'),
            $this->advisory('critical', 'ext-opcache', '>= 8.5.0, < 8.5.14', '8.5.14'),
            $this->advisory('critical', 'sapi-apache2handler', '< 8.4.31', '8.4.31'),
            $this->advisory('high', 'engine', '< 8.4.32', '8.4.32'),
        );

        self::assertSame([
            'version' => '8.4.29',
            'advisory' => 'https://github.com/php/php-src/security/advisories/GHSA-aaaa-bbbb-cccc',
        ], $check->getPatch('8.4.28-vendor', 'fpm-fcgi', ['Zend OPcache']));
        self::assertSame([], $check->getPatch('8.4.29', 'fpm-fcgi', ['Zend OPcache']));
        self::assertSame([], $check->getPatch('8.4.28', 'fpm-fcgi', []));
    }

    public function testSelectsTheHighestApplicablePatchAndSkipsWithdrawnOrMalformedEntries(): void
    {
        $check = $this->check(
            $this->advisory('critical', 'engine', '*', '8.4.30') + ['withdrawn_at' => '2026-12-02T00:00:00Z'],
            $this->advisory('critical', 'engine', 'invalid range', '8.4.33'),
            $this->advisory('critical', 'engine', '< 8.4.27', '8.4.27'),
            $this->advisory('critical', 'sapi-fpm', '>= 8.4.0, < 8.4.29', '8.4.29'),
        );

        self::assertSame('8.4.29', $check->getPatch('8.4.26', 'fpm-fcgi', [])['version']);
        self::assertSame('8.4.27', $check->getPatch('8.4.26', 'cli', [])['version']);
    }

    public function testAnUnavailableFeedDoesNotSuggestAnUpdate(): void
    {
        $handler = new MockHandler([new Response(503)]);
        $check = new PhpCriticalUpdate(new Repository(new ArrayStore()), new Client(['handler' => HandlerStack::create($handler)]));

        self::assertNull($check->getPatch('8.4.28', 'fpm-fcgi', []));
        self::assertNull($check->getPatch('8.4.28', 'fpm-fcgi', []));
    }

    private function check(array ...$advisories): PhpCriticalUpdate
    {
        $handler = new MockHandler([new Response(200, [], json_encode($advisories, \JSON_THROW_ON_ERROR))]);

        return new PhpCriticalUpdate(new Repository(new ArrayStore()), new Client(['handler' => HandlerStack::create($handler)]));
    }

    private function advisory(string $severity, string $component, string $range, string $patch): array
    {
        return [
            'ghsa_id' => 'GHSA-aaaa-bbbb-cccc',
            'severity' => $severity,
            'vulnerabilities' => [[
                'package' => ['name' => $component],
                'vulnerable_version_range' => $range,
                'patched_versions' => $patch,
            ]],
        ];
    }
}
