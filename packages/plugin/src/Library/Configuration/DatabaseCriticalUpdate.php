<?php

namespace Solspace\Freeform\Library\Configuration;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Promise\Utils as Promises;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Contracts\Cache\Repository;
use Psr\Http\Message\ResponseInterface;
use Solspace\Freeform\Library\Security\SizeLimitedStream;

final class DatabaseCriticalUpdate
{
    private const ORACLE = 'https://www.oracle.com/security-alerts/';
    private const POSTGRESQL = 'https://www.postgresql.org/support/security/';
    private const MARIADB = 'https://github.com/MariaDB/server/security/advisories/';
    private const MARIADB_API = 'https://api.github.com/repos/MariaDB/server/security-advisories?state=published&per_page=100';

    public function __construct(private Repository $cache, private ClientInterface $client) {}

    /** @return null|array{advisory: string, version?: string}|array{} Empty for no match, null when the check is unavailable. */
    public function getPatch(string $engine, string $version): ?array
    {
        if (!\in_array($engine, ['mysql', 'mariadb', 'postgresql'], true) || !self::isVersion($version)
            || ('postgresql' !== $engine && substr_count($version, '.') < 2)
        ) {
            return null;
        }

        $advisories = $this->getAdvisories($engine);
        if (null === $advisories) {
            return null;
        }

        $patch = [];
        foreach ($advisories as $entry) {
            if (version_compare($version, $entry['from'], '<') || version_compare($version, $entry['through'], '>')
                || (isset($entry['version']) && !version_compare($entry['version'], $patch['version'] ?? $version, '>'))
            ) {
                continue;
            }

            $patch = array_intersect_key($entry, ['advisory' => true, 'version' => true]);
            if ('mysql' === $engine) {
                break;
            }
        }

        return $patch;
    }

    private function getAdvisories(string $engine): ?array
    {
        $cacheKey = 'freeform-db-critical-v1-'.$engine;
        $refreshKey = $cacheKey.'-refresh';
        $cached = $this->cache->get($cacheKey);
        if ($this->cache->get($refreshKey, false)) {
            return \is_array($cached) ? $cached : null;
        }

        try {
            $advisories = match ($engine) {
                'mysql' => $this->mysqlAdvisories(),
                'mariadb' => self::mariadbAdvisories(self::read($this->client->request('GET', self::MARIADB_API, self::options('application/vnd.github+json')))),
                'postgresql' => self::postgresqlAdvisories(self::read($this->client->request('GET', self::POSTGRESQL, self::options()))),
            };
        } catch (GuzzleException|\JsonException|\RuntimeException) {
            $this->cache->put($refreshKey, true, 900);

            return \is_array($cached) ? $cached : null;
        }

        $this->cache->put($cacheKey, $advisories, 604800);
        $this->cache->put($refreshKey, true, 21600);

        return $advisories;
    }

    private function mysqlAdvisories(): array
    {
        $index = self::xpath(self::read($this->client->request('GET', self::ORACLE, self::options())));
        $notices = [];
        foreach ($index->query('//a/@href') as $href) {
            if (preg_match('~\A/security-alerts/((?:cpu|cspu)([a-z]{3}\d{4})\.html)\z~', $href->nodeValue, $parts)) {
                $date = \DateTimeImmutable::createFromFormat('!MY', $parts[2]);
                if ($date) {
                    $notices[$parts[1]] = $date->format('Y-m');
                }
            }
        }
        if (!$notices) {
            throw new \UnexpectedValueException('The Oracle advisory index is unavailable.');
        }

        arsort($notices, \SORT_STRING);
        $requests = [];
        foreach (\array_slice(array_keys($notices), 0, 6) as $notice) {
            $url = self::ORACLE.$notice;
            $requests[$url] = $this->client->requestAsync('GET', $url, self::options());
        }

        $advisories = [];
        foreach (Promises::unwrap($requests) as $url => $response) {
            $advisories = array_merge($advisories, self::mysqlMatrix(self::read($response), $url));
        }

        return $advisories;
    }

    private static function mysqlMatrix(string $html, string $url): array
    {
        $xpath = self::xpath($html);
        $heading = $xpath->query('//*[@id="AppendixMSQL"]')->item(0);
        if (!$heading && str_contains($xpath->evaluate('string(//title)'), 'Patch Update')) {
            return [];
        }

        $table = $xpath->query('//*[@id="AppendixMSQL"]/following-sibling::div[.//table][1]//table')->item(0);
        if (!$table || !$xpath->query('./thead/tr/th[normalize-space(.) = "Supported Versions Affected"]', $table)->length
            || !$xpath->query('./thead/tr/th[normalize-space(.) = "Notes"]', $table)->length
        ) {
            throw new \UnexpectedValueException('The Oracle MySQL risk matrix is unavailable.');
        }

        $advisories = [];
        foreach ($xpath->query('./tbody/tr', $table) as $row) {
            $cells = $xpath->query('./th|./td', $row);
            $score = trim($cells->item(5)?->textContent ?? '');
            $products = self::list($cells->item(1)?->textContent ?? '');
            if (!\in_array('MySQL Server', $products, true) || !is_numeric($score) || (float) $score < 9
                || trim($cells->item(2)?->textContent ?? '') === 'Client programs'
            ) {
                continue;
            }

            $affected = trim($cells->item($cells->length - 2)?->textContent ?? '');
            if (str_contains($affected, ':')) {
                if (!preg_match('/(?:\A|;\s*)MySQL Server:\s*([^;]+)/', $affected, $matches)) {
                    continue;
                }
                $affected = $matches[1];
            }

            foreach (self::list($affected) as $range) {
                $bounds = self::bounds($range);
                if ($bounds) {
                    $advisories[] = [
                        'from' => self::mysqlVersion($bounds[0]),
                        'through' => self::mysqlVersion($bounds[1]),
                        'advisory' => $url.'#AppendixMSQL',
                    ];
                }
            }
        }

        return $advisories;
    }

    private static function mariadbAdvisories(string $json): array
    {
        $feed = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        if (!str_starts_with(ltrim($json), '[') || !\is_array($feed) || !array_is_list($feed)) {
            throw new \UnexpectedValueException('The MariaDB advisory feed is unavailable.');
        }

        $advisories = [];
        foreach ($feed as $advisory) {
            $id = $advisory['ghsa_id'] ?? '';
            if (($advisory['severity'] ?? null) !== 'critical' || !empty($advisory['withdrawn_at'])
                || !\is_string($id) || !preg_match('/\AGHSA-(?:[a-z0-9]{4}-){2}[a-z0-9]{4}\z/', $id)
            ) {
                continue;
            }

            foreach ($advisory['vulnerabilities'] ?? [] as $vulnerability) {
                $fixed = array_filter(self::list($vulnerability['patched_versions'] ?? ''), self::isVersion(...));
                foreach (self::list($vulnerability['vulnerable_version_range'] ?? '') as $range) {
                    $bounds = self::bounds($range);
                    if (!$bounds) {
                        continue;
                    }

                    [$from, $through] = $bounds;
                    $branch = \array_slice(explode('.', $through), 0, 2);
                    foreach ($fixed as $patch) {
                        if (\array_slice(explode('.', $patch), 0, 2) === $branch && version_compare($patch, $through, '>')) {
                            $advisories[] = ['from' => $from, 'through' => $through, 'version' => $patch, 'advisory' => self::MARIADB.$id];
                        }
                    }
                }
            }
        }

        return $advisories;
    }

    private static function postgresqlAdvisories(string $html): array
    {
        $xpath = self::xpath($html);
        $table = $xpath->query('//table[thead/tr/th[normalize-space(.) = "Affected"] and thead/tr/th[normalize-space(.) = "Fixed"]]')->item(0);
        if (!$table) {
            throw new \UnexpectedValueException('The PostgreSQL advisory table is unavailable.');
        }

        $advisories = [];
        foreach ($xpath->query('./tbody/tr', $table) as $row) {
            $cells = $xpath->query('./td', $row);
            $score = $xpath->evaluate('normalize-space(./td[4]/a[1])', $row);
            $cve = $xpath->evaluate('normalize-space(./td[1]//a[1])', $row);
            if (!is_numeric($score) || (float) $score < 9 || !preg_match('/\ACVE-\d{4}-\d{4,}\z/', $cve)
                || !str_starts_with(trim($cells->item(3)?->textContent ?? ''), 'core server')
            ) {
                continue;
            }

            $branches = self::list($cells->item(1)?->textContent ?? '');
            foreach (self::list($cells->item(2)?->textContent ?? '') as $patch) {
                if (self::isVersion($patch) && \in_array(substr($patch, 0, strrpos($patch, '.')), $branches, true)) {
                    $branch = substr($patch, 0, strrpos($patch, '.'));
                    $advisories[] = ['from' => $branch.'.0', 'through' => $patch, 'version' => $patch, 'advisory' => self::POSTGRESQL.$cve.'/'];
                }
            }
        }

        return $advisories;
    }

    private static function list(mixed $text): array
    {
        return \is_string($text) ? preg_split('/\s*,\s*/', trim($text), flags: \PREG_SPLIT_NO_EMPTY) : [];
    }

    private static function bounds(string $range): ?array
    {
        [$from, $through] = array_pad(preg_split('/\s*[-–]\s*/u', $range, 2), 2, null);
        $through ??= $from;

        return self::isVersion($from) && self::isVersion($through) && version_compare($from, $through, '<=') ? [$from, $through] : null;
    }

    private static function isVersion(string $version): bool
    {
        return (bool) preg_match('/\A\d+(?:\.\d+){1,3}\z/', $version);
    }

    private static function mysqlVersion(string $version): string
    {
        return 1 === substr_count($version, '.') ? $version.'.0' : $version;
    }

    private static function options(string $accept = 'text/html'): array
    {
        return [
            'headers' => ['Accept' => $accept, 'User-Agent' => 'Freeform-Security-Checkup'],
            'allow_redirects' => false,
            'verify' => true,
            'cookies' => false,
            'connect_timeout' => 1,
            'timeout' => 3,
            'sink' => new SizeLimitedStream(Utils::streamFor(''), 2097152),
        ];
    }

    private static function read(ResponseInterface $response): string
    {
        if (200 !== $response->getStatusCode()) {
            throw new \UnexpectedValueException('Unable to read the database security advisory.');
        }

        return (string) $response->getBody();
    }

    private static function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        if ('' === $html || !$document->loadHTML($html, \LIBXML_NONET | \LIBXML_NOERROR | \LIBXML_NOWARNING)) {
            throw new \UnexpectedValueException('Invalid database security advisory.');
        }

        return new \DOMXPath($document);
    }
}
