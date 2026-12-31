<?php

namespace Solspace\Freeform\Library\Configuration;

use Composer\Semver\Semver;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Contracts\Cache\Repository;
use Solspace\Freeform\Library\Security\SizeLimitedStream;

final class PhpCriticalUpdate
{
    private const ADVISORIES = 'https://api.github.com/repos/php/php-src/security-advisories';
    private const CACHE_KEY = 'freeform-php-critical-advisories-v2';

    public function __construct(private Repository $cache, private ClientInterface $client) {}

    /** @return null|array{version: string, advisory: string}|array{} Empty for no match, null when the check is unavailable. */
    public function getPatch(string $phpVersion, string $sapi, array $extensions): ?array
    {
        if (!preg_match('/\A(\d+\.\d+)\.\d+/', $phpVersion, $installed)) {
            return null;
        }
        $advisories = $this->getAdvisories();
        if (null === $advisories) {
            return null;
        }

        [$version, $branch] = $installed;
        $components = ['php-src', 'engine', 'sapi-'.$sapi];
        if ('fpm-fcgi' === $sapi) {
            $components[] = 'sapi-fpm';
        }
        foreach ($extensions as $extension) {
            $extension = strtolower($extension);
            $components[] = 'ext-'.('zend opcache' === $extension ? 'opcache' : $extension);
        }

        $result = [];
        foreach ($advisories as $advisory) {
            $patch = $advisory['patch'];
            if (!str_starts_with($patch, $branch.'.')
                || !version_compare($patch, $result['version'] ?? $version, '>')
                || !\in_array($advisory['component'], $components, true)
            ) {
                continue;
            }

            try {
                if (Semver::satisfies($version, $advisory['range'])) {
                    $result = [
                        'version' => $patch,
                        'advisory' => 'https://github.com/php/php-src/security/advisories/'.$advisory['id'],
                    ];
                }
            } catch (\UnexpectedValueException) {
                // Skip ranges Composer cannot interpret.
            }
        }

        return $result;
    }

    private function getAdvisories(): ?array
    {
        $cached = $this->cache->get(self::CACHE_KEY);
        if (null !== $cached) {
            return \is_array($cached) ? $cached : null;
        }

        try {
            $response = $this->client->request('GET', self::ADVISORIES, [
                'query' => ['state' => 'published', 'sort' => 'published', 'per_page' => 100],
                'headers' => [
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'Freeform-Security-Checkup',
                    'X-GitHub-Api-Version' => '2022-11-28',
                ],
                'allow_redirects' => false,
                'verify' => true,
                'cookies' => false,
                'connect_timeout' => 1,
                'timeout' => 3,
                'sink' => new SizeLimitedStream(Utils::streamFor(''), 2097152),
            ]);
            $advisories = json_decode((string) $response->getBody(), true, 32, \JSON_THROW_ON_ERROR);
            if (200 !== $response->getStatusCode() || !\is_array($advisories) || !array_is_list($advisories)) {
                throw new \UnexpectedValueException('Invalid PHP advisory feed response.');
            }

            $critical = [];
            foreach ($advisories as $advisory) {
                $id = $advisory['ghsa_id'] ?? '';
                $issues = $advisory['vulnerabilities'] ?? null;
                if ('critical' !== ($advisory['severity'] ?? null)
                    || !empty($advisory['withdrawn_at'])
                    || !\is_string($id) || !preg_match('/\AGHSA-(?:[a-z0-9]{4}-){2}[a-z0-9]{4}\z/', $id)
                    || !\is_array($issues)
                ) {
                    continue;
                }

                foreach ($issues as $issue) {
                    $patch = $issue['patched_versions'] ?? null;
                    $range = $issue['vulnerable_version_range'] ?? null;
                    $component = $issue['package']['name'] ?? null;
                    if (\is_string($patch) && preg_match('/\A\d+\.\d+\.\d+\z/', $patch) && \is_string($range) && '' !== $range && \is_string($component)) {
                        $critical[] = ['id' => $id, 'component' => $component, 'range' => $range, 'patch' => $patch];
                    }
                }
            }
        } catch (GuzzleException|\JsonException|\RuntimeException) {
            $this->cache->put(self::CACHE_KEY, false, 300);

            return null;
        }

        $this->cache->put(self::CACHE_KEY, $critical, 21600);

        return $critical;
    }
}
