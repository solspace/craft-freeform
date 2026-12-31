<?php

namespace Solspace\Freeform\Library\Configuration;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Contracts\Cache\Repository;
use Solspace\Freeform\Library\Security\SizeLimitedStream;

final class DatabaseSupportSchedule
{
    private const SOURCE = 'https://endoflife.date/api/v1/products/';

    public function __construct(private Repository $cache, private ClientInterface $client) {}

    public function isEndOfLife(string $engine, string $version, string $today): ?bool
    {
        if (!\in_array($engine, ['mysql', 'mariadb', 'postgresql'], true)
            || !preg_match('/\A(\d+)(?:\.(\d+))?(?:\.\d+)*\z/', $version, $parts)
        ) {
            return null;
        }

        if ('postgresql' === $engine && (int) $parts[1] >= 10) {
            $branch = $parts[1];
        } elseif (isset($parts[2])) {
            $branch = $parts[1].'.'.$parts[2];
        } else {
            return null;
        }

        $endOfLife = $this->getSchedule($engine)[$branch] ?? null;

        return \is_string($endOfLife) ? $today >= $endOfLife : $endOfLife;
    }

    private function getSchedule(string $engine): array
    {
        $cacheKey = 'freeform-db-support-v1-'.$engine;
        $refreshKey = $cacheKey.'-refresh';
        $cached = $this->cache->get($cacheKey);
        if ($this->cache->get($refreshKey, false)) {
            return \is_array($cached) ? $cached : [];
        }

        try {
            $response = $this->client->request('GET', self::SOURCE.$engine, [
                'headers' => ['Accept' => 'application/json', 'User-Agent' => 'Freeform-Security-Checkup'],
                'allow_redirects' => false,
                'verify' => true,
                'cookies' => false,
                'connect_timeout' => 1,
                'timeout' => 3,
                'sink' => new SizeLimitedStream(Utils::streamFor(''), 262144),
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new \UnexpectedValueException('Unable to read the database support schedule.');
            }

            $schedule = self::parse((string) $response->getBody(), $engine);
        } catch (GuzzleException|\JsonException|\RuntimeException) {
            $this->cache->put($refreshKey, true, 900);

            return \is_array($cached) ? $cached : [];
        }

        $this->cache->put($cacheKey, $schedule, 2592000);
        $this->cache->put($refreshKey, true, 86400);

        return $schedule;
    }

    private static function parse(string $body, string $engine): array
    {
        $product = json_decode($body, true, flags: \JSON_THROW_ON_ERROR)['result'] ?? null;
        if (($product['name'] ?? null) !== $engine || !\is_array($product['releases'] ?? null)) {
            throw new \UnexpectedValueException('Invalid database support schedule.');
        }

        $schedule = [];
        foreach ($product['releases'] as $release) {
            $branch = $release['name'] ?? null;
            $ended = $release['isEol'] ?? null;
            $date = $release['eolFrom'] ?? null;
            if (!\is_string($branch) || !preg_match('/\A\d+(?:\.\d+)?\z/', $branch)
                || !\is_bool($ended) || !\array_key_exists('eolFrom', $release)
                || (null !== $date && !self::isDate($date)) || isset($schedule[$branch])
            ) {
                throw new \UnexpectedValueException('Invalid database release in the support schedule.');
            }

            $schedule[$branch] = $date ?? $ended;
        }

        if (!$schedule) {
            throw new \UnexpectedValueException('The database support schedule is empty.');
        }

        return $schedule;
    }

    private static function isDate(mixed $value): bool
    {
        return \is_string($value)
            && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
