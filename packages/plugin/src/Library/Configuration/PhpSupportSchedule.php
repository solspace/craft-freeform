<?php

namespace Solspace\Freeform\Library\Configuration;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use Solspace\Freeform\Library\Security\SizeLimitedStream;
use yii\caching\CacheInterface;

final class PhpSupportSchedule
{
    private const SOURCE = 'https://www.php.net/supported-versions.php';
    private const CACHE_KEY = 'freeform-php-support-schedule-v1';

    public function __construct(private CacheInterface $cache, private ClientInterface $client) {}

    public function isActive(string $version, string $today): bool
    {
        $branch = implode('.', \array_slice(explode('.', $version), 0, 2));
        $activeUntil = $this->getSchedule()[$branch][0] ?? null;

        return null !== $activeUntil && $today <= $activeUntil;
    }

    public function getStatus(string $version, string $today): ?string
    {
        $branch = implode('.', \array_slice(explode('.', $version), 0, 2));
        $schedule = $this->getSchedule();
        if (isset($schedule[$branch])) {
            [$active, $security] = $schedule[$branch];

            return match (true) {
                $today <= $active => 'active',
                $today <= $security => 'security',
                default => 'unsupported',
            };
        }

        return isset($this->getSchedule(ended: true)[$branch]) ? 'unsupported' : null;
    }

    private function getSchedule(bool $ended = false): array
    {
        $cacheKey = $ended ? self::CACHE_KEY.'-eol' : self::CACHE_KEY;
        $refreshKey = $cacheKey.'-refresh';
        $cached = $this->cache->get($cacheKey);
        if (false !== $this->cache->get($refreshKey)) {
            return \is_array($cached) ? $cached : [];
        }

        try {
            $response = $this->client->request('GET', $ended ? 'https://www.php.net/eol.php' : self::SOURCE, [
                'headers' => [
                    'Accept' => 'text/html',
                    'Accept-Language' => 'en',
                    'User-Agent' => 'Freeform-Security-Checkup',
                ],
                'allow_redirects' => false,
                'verify' => true,
                'cookies' => false,
                'connect_timeout' => 1,
                'timeout' => 3,
                'sink' => new SizeLimitedStream(Utils::streamFor(''), 262144),
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new \UnexpectedValueException('Unable to read the PHP support schedule.');
            }

            $schedule = $ended ? self::parseEnded((string) $response->getBody()) : self::parse((string) $response->getBody());
        } catch (GuzzleException|\RuntimeException) {
            $this->cache->set($refreshKey, true, 900);

            return \is_array($cached) ? $cached : [];
        }

        $this->cache->set($cacheKey, $schedule, 2592000);
        $this->cache->set($refreshKey, true, 86400);

        return $schedule;
    }

    private static function parse(string $html): array
    {
        $xpath = self::xpath($html);
        $table = $xpath->query('//table[thead/tr/th[normalize-space(.) = "Active Support Until"]]')->item(0);
        if (!$table) {
            throw new \UnexpectedValueException('The PHP support table could not be found.');
        }

        $columns = [];
        $index = 0;
        foreach ($xpath->query('./thead/tr/th', $table) as $heading) {
            $columns[$xpath->evaluate('normalize-space(.)', $heading)] = $index;
            $index += max(1, (int) $heading->getAttribute('colspan'));
        }
        if (!isset($columns['Branch'], $columns['Active Support Until'], $columns['Security Support Until'])) {
            throw new \UnexpectedValueException('The PHP support table is missing required columns.');
        }

        $schedule = [];
        foreach ($xpath->query('./tbody/tr', $table) as $row) {
            $cells = $xpath->query('./td', $row);
            $branch = trim($cells->item($columns['Branch'])?->textContent ?? '');
            $active = self::parseDate($cells->item($columns['Active Support Until'])?->textContent ?? '');
            $security = self::parseDate($cells->item($columns['Security Support Until'])?->textContent ?? '');
            if (!preg_match('/\A\d+\.\d+\z/', $branch) || isset($schedule[$branch]) || !$active || !$security || $active > $security) {
                throw new \UnexpectedValueException('The PHP support table contains an invalid branch or date.');
            }

            $schedule[$branch] = [$active, $security];
        }
        if (!$schedule) {
            throw new \UnexpectedValueException('The PHP support table is empty.');
        }

        return $schedule;
    }

    private static function parseEnded(string $html): array
    {
        $xpath = self::xpath($html);
        $table = $xpath->query('//table[thead/tr/th[normalize-space(.) = "Branch"] and thead/tr/th[normalize-space(.) = "Last Release"]]')->item(0);
        if (!$table) {
            throw new \UnexpectedValueException('The unsupported PHP branches table could not be found.');
        }

        $ended = [];
        foreach ($xpath->query('./tbody/tr/td[1]', $table) as $cell) {
            $branch = trim($cell->textContent);
            if (preg_match('/\A\d+\.\d+\z/', $branch)) {
                $ended[$branch] = true;
            }
        }

        if (!$ended) {
            throw new \UnexpectedValueException('The unsupported PHP branches table is empty.');
        }

        return $ended;
    }

    private static function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        if ('' === $html || !$document->loadHTML($html, \LIBXML_NONET | \LIBXML_NOERROR | \LIBXML_NOWARNING)) {
            throw new \UnexpectedValueException('Invalid PHP support schedule.');
        }

        return new \DOMXPath($document);
    }

    private static function parseDate(string $text): ?string
    {
        $text = trim($text);
        if (!preg_match('/\A\d{1,2} [A-Za-z]{3} \d{4}\z/', $text)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!j M Y', $text, new \DateTimeZone('UTC'));

        return $date && $date->format('j M Y') === $text ? $date->format('Y-m-d') : null;
    }
}
