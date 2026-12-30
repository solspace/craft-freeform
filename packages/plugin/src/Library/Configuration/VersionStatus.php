<?php

namespace Solspace\Freeform\Library\Configuration;

use craft\helpers\App;
use craft\models\Update;
use GuzzleHttp\Client;
use Solspace\Freeform\Freeform;
use yii\db\Exception as DbException;

final class VersionStatus
{
    public static function canViewUpdates(): bool
    {
        $utilities = \Craft::$app->getUtilities();
        $updates = $utilities->getUtilityTypeById('updates');

        return null !== $updates && $utilities->checkAuthorization($updates);
    }

    public static function getGroup(mixed $group, bool $diagnostics = false): ?array
    {
        return match ($group) {
            'craft' => self::getCraftVersionSummary($diagnostics),
            'php' => self::getPhpVersionSummary($diagnostics),
            'database' => self::getDatabaseVersionSummary($diagnostics),
            default => null,
        };
    }

    public static function getInstalledVersions(): array
    {
        return [
            'freeform' => ['version' => Freeform::getInstance()->getVersion()],
            'craft' => ['version' => \Craft::$app->getVersion()],
            'php' => ['version' => \PHP_VERSION],
            'database' => self::getInstalledDatabase(),
        ];
    }

    private static function getCraftVersionSummary(bool $diagnostics): array
    {
        $app = \Craft::$app;
        $plugin = Freeform::getInstance();
        $service = $app->getUpdates();
        $updates = $service->getUpdates();
        $hasUpdateInfo = (bool) $app->getCache()->get($service->cacheKey);

        $versions = [
            'freeform' => self::updateStatus($plugin->getVersion(), $updates->plugins[$plugin->id] ?? null, $hasUpdateInfo),
            'craft' => self::updateStatus($app->getVersion(), $updates->cms, $hasUpdateInfo),
        ];

        if ($diagnostics) {
            $schedule = new CraftSupportSchedule($app->getCache(), new Client());
            $versions['craft']['support'] = $schedule->getStatus($app->getVersion(), gmdate('Y-m-d')) ?? 'unknownSupport';
            $versions['freeform']['support'] = match ($updates->plugins[$plugin->id]->status ?? null) {
                Update::STATUS_ELIGIBLE => 'updateAccess',
                Update::STATUS_EXPIRED => 'expiredAccess',
                Update::STATUS_BREAKPOINT => 'reviewAccess',
                default => 'unknownAccess',
            };
        }

        return $versions;
    }

    private static function getPhpVersionSummary(bool $diagnostics): array
    {
        $cache = \Craft::$app->getCache();
        $client = new Client();
        $patch = (new PhpCriticalUpdate($cache, $client))->getPatch(\PHP_VERSION, \PHP_SAPI, get_loaded_extensions());
        $support = (new PhpSupportSchedule($cache, $client))->getStatus(\PHP_VERSION, gmdate('Y-m-d'));
        if ($diagnostics) {
            return ['php' => [
                'version' => \PHP_VERSION,
                'criticalPatch' => $patch,
                'status' => self::advisoryStatus($patch),
                'support' => $support ?? 'unknownSupport',
            ]];
        }

        return [
            'php' => [
                'version' => \PHP_VERSION,
                'criticalPatch' => $patch,
                'status' => self::checkupStatus($patch, $support),
            ],
        ];
    }

    private static function getDatabaseVersionSummary(bool $diagnostics): array
    {
        $database = self::getInstalledDatabase();
        $engine = strtolower($database['engine']);
        $cache = \Craft::$app->getCache();
        $client = new Client();
        $ended = (new DatabaseSupportSchedule($cache, $client))->isEndOfLife($engine, $database['version'], gmdate('Y-m-d'));
        $patch = (new DatabaseCriticalUpdate($cache, $client))->getPatch($engine, $database['version']);
        $support = match ($ended) {
            true => 'unsupported',
            false => 'supported',
            null => null,
        };

        if ($diagnostics) {
            return ['database' => $database + [
                'criticalPatch' => $patch,
                'status' => self::advisoryStatus($patch),
                'support' => $support ?? 'unknownSupport',
            ]];
        }

        return ['database' => $database + [
            'criticalPatch' => $patch,
            'status' => self::checkupStatus($patch, $support),
        ]];
    }

    private static function checkupStatus(?array $patch, ?string $support): ?string
    {
        return match (true) {
            'unsupported' === $support => 'unsupported',
            !empty($patch) => null,
            null === $patch || null === $support => 'unknown',
            'active' === $support => 'active',
            default => 'healthy',
        };
    }

    private static function advisoryStatus(?array $patch): ?string
    {
        return match ($patch) {
            null => 'unknown',
            [] => 'noCritical',
            default => null,
        };
    }

    private static function getInstalledDatabase(): array
    {
        $db = \Craft::$app->getDb();

        try {
            $engine = $db->getDriverLabel();
            $connectionVersion = $db->getServerVersion();
        } catch (DbException|\PDOException) {
            return ['engine' => '', 'version' => ''];
        }

        $version = self::normalizeDatabaseVersion($connectionVersion, $engine);
        if ('MySQL' === $engine || ('MariaDB' === $engine && substr_count($version, '.') < 2)) {
            try {
                // MySQL-compatible connections can omit the vendor or truncate the version in their handshake.
                $server = $db->createCommand('SELECT VERSION() AS version, @@version_comment AS versionComment')->queryOne();
                $serverVersion = $server['version'] ?? '';
                if (false !== stripos($serverVersion.' '.($server['versionComment'] ?? ''), 'mariadb')) {
                    $engine = 'MariaDB';
                    $version = self::normalizeDatabaseVersion($connectionVersion, $engine);
                }

                $reportedVersion = self::normalizeDatabaseVersion($serverVersion, $engine);
                if ('' !== $reportedVersion && substr_count($reportedVersion, '.') >= substr_count($version, '.')) {
                    $version = $reportedVersion;
                }
            } catch (DbException|\PDOException) {
                // Keep the connection's metadata when the server query is unavailable.
            }
        }

        return ['engine' => $engine, 'version' => $version];
    }

    private static function normalizeDatabaseVersion(string $version, string $engine): string
    {
        // MySQL distributions can append a numeric build suffix, such as 8.4.11-12.
        if ('MySQL' === $engine
            && false === stripos($version, 'mariadb')
            && preg_match('/^(?:v|version\s*)?(\d+(?:\.\d+)+)(?=-\d)/i', $version, $matches)
        ) {
            return $matches[1];
        }

        return rtrim(App::normalizeVersion($version), '.');
    }

    private static function updateStatus(string $version, ?Update $update, bool $hasUpdateInfo): array
    {
        $latest = $update?->getLatest()?->version;
        $available = null !== $latest && version_compare($latest, $version, '>');

        return [
            'version' => $version,
            'available' => $available ? $latest : null,
            'status' => match (true) {
                $available && $update->getHasCritical() => 'critical',
                $available => 'update',
                $hasUpdateInfo => 'current',
                default => 'unknown',
            },
        ];
    }
}
