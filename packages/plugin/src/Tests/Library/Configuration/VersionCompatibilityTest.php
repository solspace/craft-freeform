<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\VersionCompatibility;

#[CoversClass(VersionCompatibility::class)]
final class VersionCompatibilityTest extends TestCase
{
    #[TestWith(['5.13.0', '8.6.0'])]
    #[TestWith(['5.13.0-beta.1', '8.6.0-dev'])]
    public function testNewerCraftAndPhpReleaseLinesAreFlaggedAsUntested(string $craft, string $php): void
    {
        $checks = $this->assess($craft, $php, 'MySQL', '8.3.0');

        self::assertSame('untested', $checks['craft']['compatibility']);
        self::assertSame('untested', $checks['php']['compatibility']);
        self::assertSame('compatible', $checks['database']['compatibility']);
        self::assertSame('compatible', $checks['freeform']['compatibility']);
    }

    #[TestWith(['8.2.36'])]
    #[TestWith(['8.3.37'])]
    #[TestWith(['8.4.28'])]
    #[TestWith(['8.5.13'])]
    #[TestWith(['8.5.100'])]
    public function testPhpShowsTheTestedRange(string $version): void
    {
        $php = $this->assess('5.12.6', $version, 'MySQL', '8.4.0')['php'];

        self::assertSame('tested', $php['compatibility']);
        self::assertSame('PHP 8.2–8.5', $php['tested']);
    }

    #[TestWith(['MySQL', '8.0.46', 'MySQL 8.0, 8.4'])]
    #[TestWith(['MySQL', '8.4.13', 'MySQL 8.0, 8.4'])]
    #[TestWith(['MariaDB', '11.8.1', 'MariaDB 11.8'])]
    #[TestWith(['PostgreSQL', '16.2', 'PostgreSQL 16'])]
    public function testDatabaseShowsTheEngineAndTestedReleaseLine(string $engine, string $version, string $expected): void
    {
        $database = $this->assess('5.12.6', '8.2.0', $engine, $version)['database'];

        self::assertSame('tested', $database['compatibility']);
        self::assertSame($expected, $database['tested']);
    }

    public function testUsesTheInstalledPackageConstraintsAndActualTestLines(): void
    {
        $checks = $this->assess('5.12.6', '8.2.0', 'MariaDB', '11.8.1');
        self::assertSame('tested', $checks['craft']['compatibility']);
        self::assertSame('Craft 5.12', $checks['craft']['tested']);
        self::assertSame('Tested through {versions}', $checks['craft']['testedLabel']);
        self::assertSame('tested', $checks['php']['compatibility']);
        self::assertSame('tested', $checks['database']['compatibility']);

        $checks = $this->assess('5.12.5', '8.1.34', 'MySQL', '8.0.16');
        foreach ($checks as $check) {
            self::assertSame('incompatible', $check['compatibility']);
        }
    }

    #[TestWith(['PostgreSQL', '13.0', 'compatible'])]
    #[TestWith(['PostgreSQL', '12.99', 'incompatible'])]
    #[TestWith(['MariaDB', '10.4.6', 'compatible'])]
    #[TestWith(['MariaDB', '10.4.5', 'incompatible'])]
    #[TestWith(['MySQL', '8.0.17', 'tested'])]
    #[TestWith(['', '', 'unverified'])]
    public function testChecksTheMinimumForTheDetectedEngine(string $engine, string $version, string $expected): void
    {
        self::assertSame($expected, $this->assess('5.12.6', '8.2.0', $engine, $version)['database']['compatibility']);
    }

    #[TestWith(['5.12.6', '8.4.29', 'Percona', '8.4.11-12', 'compatible', 'unverified'])]
    #[TestWith(['5.12.6', '8.4.29', 'MySQL', '8.0.16', 'compatible', 'incompatible'])]
    #[TestWith(['5.12.5', '8.4.29', 'Percona', '8.4.11-12', 'incompatible', 'unverified'])]
    #[TestWith(['5.12.6', '8.1.34', 'Percona', '8.4.11-12', 'incompatible', 'unverified'])]
    #[TestWith(['', '8.4.29', 'MySQL', '8.4.13', 'unverified', 'tested'])]
    public function testFreeformCompatibilityUsesCraftAndPhp(string $craft, string $php, string $engine, string $database, string $freeformStatus, string $databaseStatus): void
    {
        $checks = $this->assess($craft, $php, $engine, $database);

        self::assertSame($freeformStatus, $checks['freeform']['compatibility']);
        self::assertSame($databaseStatus, $checks['database']['compatibility']);
    }

    private function assess(string $craft, string $php, string $engine, string $database): array
    {
        return VersionCompatibility::assess([
            'freeform' => ['version' => '5.19.13'],
            'craft' => ['version' => $craft],
            'php' => ['version' => $php],
            'database' => ['engine' => $engine, 'version' => $database],
        ], ['craftcms/cms' => '^5.12.6', 'php' => '^8.2'], ['php' => '^8.2']);
    }
}
