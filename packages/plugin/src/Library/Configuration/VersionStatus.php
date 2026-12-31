<?php

namespace Solspace\Freeform\Library\Configuration;

use Composer\InstalledVersions;
use Composer\Semver\Semver;
use CraftCms\Cms\Support\Facades\Updates;
use CraftCms\Cms\Update\Data\Update;
use CraftCms\Cms\Update\Data\UpdateRelease;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Database\DatabaseVersion;

final class VersionStatus
{
    // Published Craft 6 minimum versions. SQLite is experimental and has no stable compatibility badge.
    private const DATABASE_MINIMUMS = [
        'MySQL' => '8.0.17',
        'MariaDB' => '10.4.6',
        'PostgreSQL' => '13.0',
    ];

    public function cards(bool $check = false): array
    {
        $freeform = (string) Freeform::getInstance()->getVersion();
        $craft = (string) InstalledVersions::getPrettyVersion('craftcms/cms');
        $database = DatabaseVersion::read(DB::connection());
        $freeformRequirements = self::requirements('solspace/craft-freeform');
        $craftRequirements = self::requirements('craftcms/cms');
        $craftCompatibility = self::compatibility($craft, $freeformRequirements['craftcms/cms'] ?? null);
        $phpCompatibility = self::compatibility(\PHP_VERSION, $freeformRequirements['php'] ?? null, $craftRequirements['php'] ?? null);
        $versions = [
            'Freeform' => ['version' => $freeform, 'compatibility' => match (true) {
                'incompatible' === $craftCompatibility || 'incompatible' === $phpCompatibility => 'incompatible',
                'compatible' === $craftCompatibility && 'compatible' === $phpCompatibility => 'compatible',
                default => 'unverified',
            }],
            'Craft CMS' => ['version' => $craft, 'compatibility' => $craftCompatibility],
            'PHP' => ['version' => \PHP_VERSION, 'compatibility' => $phpCompatibility],
            $database['engine'] => [
                'version' => $database['version'],
                'compatibility' => isset(self::DATABASE_MINIMUMS[$database['engine']])
                    ? self::compatibility($database['version'], '>='.self::DATABASE_MINIMUMS[$database['engine']])
                    : 'unverified',
            ],
        ];
        if (!$check) {
            return array_map(static fn (array $item): array => $item + ['status' => 'checking'], $versions);
        }

        $updates = Updates::getUpdates();
        $hasUpdateInfo = null !== ($updates->dateFetched ?? null);

        $cache = Cache::store();
        $client = new Client();
        $today = gmdate('Y-m-d');
        $php = (new PhpSupportSchedule($cache, $client))->getStatus(\PHP_VERSION, $today);
        $engine = strtolower($database['engine']);
        $databaseEnded = (new DatabaseSupportSchedule($cache, $client))->isEndOfLife($engine, $database['version'], $today);
        $phpPatch = (new PhpCriticalUpdate($cache, $client))->getPatch(\PHP_VERSION, \PHP_SAPI, get_loaded_extensions());
        $databasePatch = (new DatabaseCriticalUpdate($cache, $client))->getPatch($engine, $database['version']);

        return [
            'Freeform' => $versions['Freeform'] + self::releaseStatus($freeform, $updates->plugins['freeform'] ?? null, $hasUpdateInfo),
            'Craft CMS' => $versions['Craft CMS'] + self::releaseStatus($craft, $updates->cms, $hasUpdateInfo),
            'PHP' => $versions['PHP'] + self::platformStatus($php ?? 'unknownSupport', $phpPatch),
            $database['engine'] => $versions[$database['engine']] + self::platformStatus(
                match ($databaseEnded) {
                    true => 'unsupported',
                    false => 'supported',
                    null => 'unknownSupport',
                },
                $databasePatch,
            ),
        ];
    }

    /** @return array{version: string, status: string, available: ?string} */
    public static function releaseStatus(string $version, ?Update $update, bool $hasUpdateInfo): array
    {
        $releases = array_filter($update?->releases ?? [], static fn (UpdateRelease $release): bool => version_compare($release->version, $version, '>'));
        $latest = reset($releases);
        $critical = $update && array_any($releases, static fn (UpdateRelease $release): bool => $release->isCritical($update));

        return [
            'version' => $version,
            'available' => $latest ? $latest->version : null,
            'status' => match (true) {
                $critical => 'critical',
                false !== $latest => 'update',
                $hasUpdateInfo => 'current',
                default => 'unknownUpdates',
            },
        ];
    }

    private static function platformStatus(string $support, ?array $patch): array
    {
        return [
            'status' => $support,
            'criticalPatch' => $patch,
            'advisoriesUnavailable' => null === $patch,
        ];
    }

    private static function compatibility(string $version, ?string ...$constraints): string
    {
        if ('' === $version) {
            return 'unverified';
        }

        try {
            foreach (array_filter($constraints) as $constraint) {
                if (!Semver::satisfies($version, $constraint)) {
                    return 'incompatible';
                }
            }
        } catch (\UnexpectedValueException) {
            return 'unverified';
        }

        return \in_array(null, $constraints, true) ? 'unverified' : 'compatible';
    }

    private static function requirements(string $package): array
    {
        if (!InstalledVersions::isInstalled($package)) {
            return [];
        }
        $path = InstalledVersions::getInstallPath($package);
        if (!$path || !is_readable($path.'/composer.json')) {
            return [];
        }

        return json_decode(file_get_contents($path.'/composer.json') ?: '', true)['require'] ?? [];
    }
}
