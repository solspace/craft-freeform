<?php

namespace Solspace\Freeform\Library\Configuration;

use craft\db\Connection;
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

        $server = [];
        if ('MySQL' === $engine || ('MariaDB' === $engine && substr_count(self::normalizeDatabaseVersion($connectionVersion, $engine), '.') < 2)) {
            try {
                // MySQL-compatible connections can omit the vendor or truncate the version in their handshake.
                $server = $db->createCommand('SELECT VERSION() AS version, @@version_comment AS versionComment')->queryOne();
            } catch (DbException|\PDOException) {
                // Keep the connection's metadata when the server query is unavailable.
            }
        }

        $serverVersion = $server['version'] ?? '';
        if ('MySQL' === $engine) {
            $metadata = $connectionVersion.' '.$serverVersion.' '.($server['versionComment'] ?? '');
            $engine = match (true) {
                false !== stripos($metadata, 'mariadb') => 'MariaDB',
                false !== stripos($metadata, 'percona'), self::hasPerconaBackupLocks($db) => 'Percona',
                default => 'MySQL',
            };
        }

        $version = self::normalizeDatabaseVersion($connectionVersion, $engine);
        $reportedVersion = self::normalizeDatabaseVersion($serverVersion, $engine);
        $separator = 'Percona' === $engine ? '/[.-]/' : '/\./';
        if ('' !== $reportedVersion && preg_match_all($separator, $reportedVersion) >= preg_match_all($separator, $version)) {
            $version = $reportedVersion;
        }

        return ['engine' => $engine, 'version' => $version];
    }

    private static function hasPerconaBackupLocks(Connection $db): bool
    {
        try {
            // Managed Percona servers can omit the vendor from both version strings.
            return 'have_backup_locks' === $db->createCommand("SHOW GLOBAL VARIABLES WHERE Variable_name = 'have_backup_locks'")->queryScalar();
        } catch (DbException|\PDOException) {
            return false;
        }
    }

    private static function normalizeDatabaseVersion(string $version, string $engine): string
    {
        // Percona includes the numeric build suffix in its release version.
        if (\in_array($engine, ['MySQL', 'Percona'], true)
            && preg_match('/^(?:v|version\s*)?(\d+(?:\.\d+)+)(-\d+)/i', $version, $matches)
        ) {
            return 'Percona' === $engine ? $matches[1].$matches[2] : $matches[1];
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
