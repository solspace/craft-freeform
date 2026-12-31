<?php

namespace Solspace\Freeform\Library\Database;

use Illuminate\Database\Connection;

final class DatabaseVersion
{
    /** @return array{engine: string, version: string} */
    public static function read(Connection $connection): array
    {
        $engine = match ($connection->getDriverName()) {
            'mysql' => 'MySQL',
            'mariadb' => 'MariaDB',
            'pgsql' => 'PostgreSQL',
            'sqlite' => 'SQLite',
            'sqlsrv' => 'SQL Server',
            default => $connection->getDriverName(),
        };

        try {
            $handshake = $connection->getServerVersion();
        } catch (\RuntimeException) {
            $handshake = '';
        }

        $version = self::normalize($handshake, $engine);
        if ('MySQL' !== $engine && 'MariaDB' !== $engine) {
            return ['engine' => $engine, 'version' => $version];
        }

        try {
            $server = $connection->selectOne('SELECT VERSION() AS version, @@version_comment AS version_comment');
        } catch (\PDOException) {
            $server = null;
        }
        $reported = (string) ($server->version ?? '');
        $metadata = $handshake.' '.$reported.' '.($server->version_comment ?? '');
        $engine = match (true) {
            'MariaDB' === $engine, str_contains(strtolower($metadata), 'mariadb') => 'MariaDB',
            str_contains(strtolower($metadata), 'percona'), self::hasPerconaBackupLocks($connection) => 'Percona',
            default => 'MySQL',
        };
        $version = self::normalize($handshake, $engine);
        $reported = self::normalize($reported, $engine);
        $separator = 'Percona' === $engine ? '/[.-]/' : '/\./';
        if ('' !== $reported && preg_match_all($separator, $reported) >= preg_match_all($separator, $version)) {
            $version = $reported;
        }

        return ['engine' => $engine, 'version' => $version];
    }

    private static function normalize(string $version, string $engine): string
    {
        if ('MariaDB' === $engine && str_starts_with($version, '5.5.5-')) {
            $version = substr($version, 6);
        }
        if (preg_match('/^(?:PostgreSQL\s+|v|version\s*)?(\d+(?:\.\d+)+)(-\d+)?/i', $version, $matches)) {
            return $matches[1].('Percona' === $engine ? ($matches[2] ?? '') : '');
        }

        return '';
    }

    private static function hasPerconaBackupLocks(Connection $connection): bool
    {
        try {
            return null !== $connection->selectOne("SHOW GLOBAL VARIABLES WHERE Variable_name = 'have_backup_locks'");
        } catch (\PDOException) {
            return false;
        }
    }
}
