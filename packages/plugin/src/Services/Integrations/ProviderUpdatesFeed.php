<?php

namespace Solspace\Freeform\Services\Integrations;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use Psr\Http\Message\ResponseInterface;

class ProviderUpdatesFeed
{
    public const ARCHIVE_URL = 'https://docs.solspace.com/craft/freeform/v5/integrations/provider-updates/';

    private const FEED_URL = 'https://docs.solspace.com/feeds/craft-freeform-provider-updates.json';
    private const CACHE_KEY = 'freeform-provider-updates-v1';
    private const MAX_BYTES = 65536;
    private const MAX_UPDATES = 10;
    private const REFRESH_AFTER = 21600;
    private const RETRY_AFTER = 900;
    private const KEEP_FOR = 2592000;

    public function __construct(
        private Repository $cache,
        private ClientInterface $client,
    ) {}

    public function getUpdates(): ?array
    {
        $cached = $this->cache->get(self::CACHE_KEY);
        $updates = $cached['updates'] ?? null;
        if (($cached['refreshAfter'] ?? 0) > time()) {
            return $updates;
        }

        $store = $this->cache->getStore();
        $lock = $store instanceof LockProvider ? $store->lock(self::CACHE_KEY.':refresh', 10) : null;
        if ($lock && !$lock->get()) {
            return $updates;
        }

        try {
            $cached = $this->cache->get(self::CACHE_KEY);
            $updates = $cached['updates'] ?? null;
            if (($cached['refreshAfter'] ?? 0) > time()) {
                return $updates;
            }

            try {
                $updates = $this->fetch();
            } catch (\Throwable) {
                $cachedAt = $cached['cachedAt'] ?? 0;
                $age = time() - $cachedAt;
                if ($age >= self::KEEP_FOR) {
                    $updates = null;
                }
                $this->cache->put(
                    self::CACHE_KEY,
                    ['updates' => $updates, 'cachedAt' => $cachedAt, 'refreshAfter' => time() + self::RETRY_AFTER],
                    max(self::RETRY_AFTER, self::KEEP_FOR - $age),
                );

                return $updates;
            }

            $now = time();
            $this->cache->put(
                self::CACHE_KEY,
                ['updates' => $updates, 'cachedAt' => $now, 'refreshAfter' => $now + self::REFRESH_AFTER],
                self::KEEP_FOR,
            );

            return $updates;
        } finally {
            $lock?->release();
        }
    }

    private function fetch(): array
    {
        $buffer = Utils::streamFor('');
        $sink = FnStream::decorate($buffer, [
            'write' => static function (string $data) use ($buffer): int {
                if ($buffer->tell() + \strlen($data) > self::MAX_BYTES) {
                    throw new \UnexpectedValueException('Provider feed exceeds the size limit.');
                }

                return $buffer->write($data);
            },
        ]);

        $response = $this->client->request('GET', self::FEED_URL, [
            'allow_redirects' => false,
            'verify' => true,
            'cookies' => false,
            'connect_timeout' => 1,
            'timeout' => 2,
            'headers' => ['Accept' => 'application/json'],
            'sink' => $sink,
            'on_headers' => static function (ResponseInterface $response): void {
                self::validateResponse($response);
            },
        ]);

        self::validateResponse($response);

        return $this->parse((string) $buffer);
    }

    private static function validateResponse(ResponseInterface $response): void
    {
        if (200 !== $response->getStatusCode()
            || 'application/json' !== strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]))
            || (int) $response->getHeaderLine('Content-Length') > self::MAX_BYTES
        ) {
            throw new \UnexpectedValueException('Invalid provider feed response.');
        }
    }

    private function parse(string $body): array
    {
        $feed = json_decode($body, true, 16, \JSON_THROW_ON_ERROR);
        if (1 !== ($feed['version'] ?? null) || !\is_array($feed['updates'] ?? null) || !array_is_list($feed['updates'])) {
            throw new \UnexpectedValueException('Invalid provider feed schema.');
        }

        $updates = [];
        foreach ($feed['updates'] as $item) {
            if (!\is_array($item)) {
                throw new \UnexpectedValueException('Invalid provider update.');
            }

            $entry = [];
            foreach (['id' => 80, 'date' => 10, 'provider' => 60, 'title' => 150, 'impact' => 15, 'summary' => 500] as $field => $limit) {
                $value = $item[$field] ?? null;
                if (!\is_string($value) || '' === trim($value) || mb_strlen($value) > $limit || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                    throw new \UnexpectedValueException('Invalid provider update field.');
                }
                $entry[$field] = $value;
            }

            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $entry['date'], new \DateTimeZone('UTC'));
            if (!$date || $date->format('Y-m-d') !== $entry['date']
                || !\in_array($entry['impact'], ['affected', 'conditional', 'unaffected', 'reviewing'], true)
                || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $entry['id'])
                || isset($updates[$entry['id']])
            ) {
                throw new \UnexpectedValueException('Invalid provider update metadata.');
            }

            // The control panel links only to the fixed documentation archive.
            $updates[$entry['id']] = $entry;
        }

        uasort($updates, static fn (array $a, array $b) => $b['date'] <=> $a['date']);

        return \array_slice(array_values($updates), 0, self::MAX_UPDATES);
    }
}
