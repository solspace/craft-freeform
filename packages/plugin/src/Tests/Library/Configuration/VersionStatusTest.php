<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use craft\db\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\VersionStatus;
use yii\caching\CacheInterface;
use yii\db\Command;
use yii\db\Exception as DbException;

#[CoversClass(VersionStatus::class)]
final class VersionStatusTest extends TestCase
{
    private mixed $previousApp;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    #[TestWith(['MySQL', '12', ['version' => '5.5.5-12.3.3-MariaDB', 'versionComment' => 'MariaDB Server'], 'MariaDB', '12.3.3'])]
    #[TestWith(['MySQL', '12.3.3', ['version' => '12.3.3', 'versionComment' => 'MariaDB Server'], 'MariaDB', '12.3.3'])]
    #[TestWith(['MariaDB', '12-MariaDB', ['version' => '12.3.3-MariaDB'], 'MariaDB', '12.3.3'])]
    #[TestWith(['MySQL', '5.5.5-12.3.3', ['version' => '12', 'versionComment' => 'MariaDB Server'], 'MariaDB', '12.3.3'])]
    #[TestWith(['MySQL', '8.0.36', ['version' => '8.0.36', 'versionComment' => 'MySQL Community Server - GPL'], 'MySQL', '8.0.36'])]
    #[TestWith(['MySQL', '8.0.36', ['version' => '8.0'], 'MySQL', '8.0.36'])]
    #[TestWith(['MySQL', '8.4.11-12', ['version' => '8.4.11-12', 'versionComment' => 'Source distribution'], 'MySQL', '8.4.11'])]
    #[TestWith(['MySQL', '12', ['version' => '8.4.11-12-log'], 'MySQL', '8.4.11'])]
    #[TestWith(['MySQL', '8.4.11-12', ['version' => '8.4.11-12', 'versionComment' => 'Source distribution'], 'Percona', '8.4.11-12', true])]
    #[TestWith(['MySQL', '8.4.11', ['version' => '8.4.11-12-log', 'versionComment' => 'Percona Server (GPL), Release 12'], 'Percona', '8.4.11-12'])]
    #[TestWith(['MySQL', '8.4.11-12', ['version' => '8.4.11', 'versionComment' => 'Percona Server (GPL), Release 12'], 'Percona', '8.4.11-12'])]
    #[TestWith(['MySQL', '8.4.11-12-Percona', false, 'Percona', '8.4.11-12'])]
    #[TestWith(['MySQL', '12', ['version' => '12', 'versionComment' => 'MariaDB Server'], 'MariaDB', '12'])]
    #[TestWith(['MySQL', '12', false, 'MySQL', '12'])]
    public function testReportsTheDatabaseIdentityInBothScreens(string $driverLabel, string $driverVersion, array|false $metadata, string $engine, string $version, bool $hasBackupLocksVariable = false): void
    {
        $command = $this->createStub(Command::class);
        $command->method('queryOne')->willReturn($metadata);
        $backupLocks = $this->createStub(Command::class);
        $backupLocks->method('queryScalar')->willReturn($hasBackupLocksVariable ? 'have_backup_locks' : false);

        $db = $this->createStub(Connection::class);
        $db->method('getDriverLabel')->willReturn($driverLabel);
        $db->method('getServerVersion')->willReturn($driverVersion);
        $db->method('createCommand')->willReturnCallback(static fn (string $sql) => match ($sql) {
            'SELECT VERSION() AS version, @@version_comment AS versionComment' => $command,
            "SHOW GLOBAL VARIABLES WHERE Variable_name = 'have_backup_locks'" => $backupLocks,
        });

        $this->assertDatabaseIdentity($db, $engine, $version);
    }

    public function testKeepsTheConnectionMetadataWhenTheVersionQueryFails(): void
    {
        $command = $this->createStub(Command::class);
        $command->method('queryOne')->willThrowException(new DbException('Metadata unavailable'));
        $command->method('queryScalar')->willThrowException(new DbException('Server variables unavailable'));

        $db = $this->createStub(Connection::class);
        $db->method('getDriverLabel')->willReturn('MySQL');
        $db->method('getServerVersion')->willReturn('8.4.11-12');
        $db->method('createCommand')->willReturn($command);

        $this->assertDatabaseIdentity($db, 'MySQL', '8.4.11');
    }

    public function testPostgresqlUsesItsConnectionMetadata(): void
    {
        $db = $this->createMock(Connection::class);
        $db->method('getDriverLabel')->willReturn('PostgreSQL');
        $db->method('getServerVersion')->willReturn('16.3');
        $db->expects(self::never())->method('createCommand');

        $this->assertDatabaseIdentity($db, 'PostgreSQL', '16.3');
    }

    private function assertDatabaseIdentity(Connection $db, string $engine, string $version): void
    {
        $advisory = 'https://www.oracle.com/security-alerts/cpuoct2026.html#AppendixMSQL';
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturnCallback(static fn (string $key): array|bool => match (true) {
            str_ends_with($key, '-refresh') => true,
            'freeform-db-critical-v1-mysql' === $key => [['from' => '8.4.0', 'through' => '8.4.12', 'advisory' => $advisory]],
            default => [],
        });
        \Craft::$app = new class($db, $cache) {
            public function __construct(private Connection $db, private CacheInterface $cache) {}

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getCache(): CacheInterface
            {
                return $this->cache;
            }
        };

        foreach ([false, true] as $diagnostics) {
            $database = VersionStatus::getGroup('database', $diagnostics)['database'];
            self::assertSame($engine, $database['engine']);
            self::assertSame($version, $database['version']);
            if ('Percona' === $engine) {
                self::assertNull($database['criticalPatch']);
                self::assertSame('unknown', $database['status']);
            } elseif ('MySQL' === $engine && '8.4.11' === $version) {
                self::assertSame(['advisory' => $advisory], $database['criticalPatch']);
            }
        }
    }
}
