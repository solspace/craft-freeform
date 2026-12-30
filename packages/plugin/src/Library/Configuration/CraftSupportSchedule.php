<?php

namespace Solspace\Freeform\Library\Configuration;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use Solspace\Freeform\Library\Security\SizeLimitedStream;
use yii\caching\CacheInterface;

final class CraftSupportSchedule
{
    private const SOURCE = 'https://craftcms.com/knowledge-base/supported-versions';
    private const CACHE_KEY = 'freeform-craft-support-schedule-v1';
    private const REFRESH_KEY = self::CACHE_KEY.'-refresh';

    public function __construct(private CacheInterface $cache, private ClientInterface $client) {}

    public function getStatus(string $version, string $today): ?string
    {
        $major = explode('.', $version, 2)[0];
        $dates = $this->getSchedule()[$major] ?? null;
        if (null === $dates) {
            return null;
        }

        [$active, $security] = $dates;

        return match (true) {
            $today <= $active => 'active',
            $today <= $security => 'security',
            default => 'unsupported',
        };
    }

    private function getSchedule(): array
    {
        $cached = $this->cache->get(self::CACHE_KEY);
        if (false !== $this->cache->get(self::REFRESH_KEY)) {
            return \is_array($cached) ? $cached : [];
        }

        try {
            $response = $this->client->request('GET', self::SOURCE, [
                'headers' => ['Accept' => 'text/html', 'Accept-Language' => 'en', 'User-Agent' => 'Freeform-Diagnostics'],
                'allow_redirects' => false,
                'verify' => true,
                'cookies' => false,
                'connect_timeout' => 1,
                'timeout' => 3,
                'sink' => new SizeLimitedStream(Utils::streamFor(''), 262144),
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new \UnexpectedValueException('Unable to read the Craft support schedule.');
            }

            $schedule = self::parse((string) $response->getBody());
        } catch (GuzzleException|\RuntimeException) {
            $this->cache->set(self::REFRESH_KEY, true, 900);

            return \is_array($cached) ? $cached : [];
        }

        $this->cache->set(self::CACHE_KEY, $schedule, 2592000);
        $this->cache->set(self::REFRESH_KEY, true, 86400);

        return $schedule;
    }

    private static function parse(string $html): array
    {
        $document = new \DOMDocument();
        if ('' === $html || !$document->loadHTML($html, \LIBXML_NONET | \LIBXML_NOERROR | \LIBXML_NOWARNING)) {
            throw new \UnexpectedValueException('Invalid Craft support schedule.');
        }

        $xpath = new \DOMXPath($document);
        $schedule = [];
        $tables = $xpath->query('//table[thead/tr/th[normalize-space(.) = "Active Support Until" or normalize-space(.) = "Active Support Ended"]]');
        foreach ($tables as $table) {
            $columns = [];
            foreach ($xpath->query('./thead/tr/th', $table) as $index => $heading) {
                $columns[trim($heading->textContent)] = $index;
            }
            $majorColumn = $columns['Major Version'] ?? null;
            $activeColumn = $columns['Active Support Until'] ?? $columns['Active Support Ended'] ?? null;
            $securityColumn = $columns['Security Support Until'] ?? $columns['Security Support Ended'] ?? null;
            if (null === $majorColumn || null === $activeColumn || null === $securityColumn) {
                continue;
            }

            foreach ($xpath->query('./tbody/tr', $table) as $row) {
                $cells = $xpath->query('./td|./th', $row);
                if (!preg_match('/\ACraft\s+CMS\s+(\d+)\z/u', trim($cells->item($majorColumn)?->textContent ?? ''), $major)) {
                    continue;
                }

                $active = self::date($cells->item($activeColumn)?->textContent ?? '');
                $security = self::date($cells->item($securityColumn)?->textContent ?? '');
                if (!$active || !$security || $active > $security || isset($schedule[$major[1]])) {
                    throw new \UnexpectedValueException('Invalid entry in the Craft support schedule.');
                }

                $schedule[$major[1]] = [$active, $security];
            }
        }

        if (!$schedule) {
            throw new \UnexpectedValueException('The Craft support schedule could not be found.');
        }

        return $schedule;
    }

    private static function date(string $text): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        if (!preg_match('/\A\d{1,2} [A-Za-z]{3} \d{4}\z/', $text)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!j M Y', $text, new \DateTimeZone('UTC'));

        return $date && $date->format('j M Y') === $text ? $date->format('Y-m-d') : null;
    }
}
