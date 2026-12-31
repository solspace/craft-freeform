<?php

namespace Solspace\Freeform\Tests\Library\Database;

use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Database\DatabaseVersion;

#[CoversClass(DatabaseVersion::class)]
final class DatabaseVersionTest extends TestCase
{
    #[TestWith(['mysql', '8.4.5', '8.4.5-0ubuntu0.1', 'Ubuntu', false, 'MySQL', '8.4.5'])]
    #[TestWith(['mysql', '8.0.44', '8.0.44-35', 'Percona Server', false, 'Percona', '8.0.44-35'])]
    #[TestWith(['mysql', '8.0.43', '8.0.43-34', 'Managed DB', true, 'Percona', '8.0.43-34'])]
    #[TestWith(['mysql', '5.5.5-10.11.8-MariaDB', '10.11.8-MariaDB', 'Debian', false, 'MariaDB', '10.11.8'])]
    #[TestWith(['mariadb', '11.4', '11.4.5-MariaDB', 'MariaDB', false, 'MariaDB', '11.4.5'])]
    public function testMySqlFamilyDetection(
        string $driver,
        string $handshake,
        string $version,
        string $comment,
        bool $backupLocks,
        string $engine,
        string $expected,
    ): void {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDriverName')->willReturn($driver);
        $connection->method('getServerVersion')->willReturn($handshake);
        $connection->method('selectOne')->willReturnMap([
            ['SELECT VERSION() AS version, @@version_comment AS version_comment', [], true, (object) ['version' => $version, 'version_comment' => $comment]],
            ["SHOW GLOBAL VARIABLES WHERE Variable_name = 'have_backup_locks'", [], true, $backupLocks ? (object) ['Variable_name' => 'have_backup_locks'] : null],
        ]);
        self::assertSame(['engine' => $engine, 'version' => $expected], DatabaseVersion::read($connection));
    }

    public function testSqliteUsesItsOwnVersionAndSkipsMySqlQueries(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDriverName')->willReturn('sqlite');
        $connection->method('getServerVersion')->willReturn('3.49.0');
        $connection->expects(self::never())->method('selectOne');

        self::assertSame(['engine' => 'SQLite', 'version' => '3.49.0'], DatabaseVersion::read($connection));
    }
}
