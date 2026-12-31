<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\DatabaseCriticalUpdate;

#[CoversNothing]
final class DatabaseCriticalUpdateTest extends TestCase
{
    public function testMysqlChecksTheServerRangeInBothTypesOfBulletin(): void
    {
        $index = '<a href="/security-alerts/cpuoct2026.html">October</a><a href="/security-alerts/cspunov2026.html">November</a>';
        $matrix = static fn (string $rows): string => '<h4 id="AppendixMSQL">MySQL Risk Matrix</h4><div><table>'
            .'<thead><tr><th>Supported Versions Affected</th><th>Notes</th></tr></thead><tbody>'.$rows.'</tbody></table></div>';
        $row = static fn (string $product, string $score, string $range): string => '<tr><th>CVE-2026-12345</th><td>'.$product
            .'</td><td>Server</td><td>Network</td><td>Yes</td><td>'.$score.'</td><td>'.$range.'</td><td></td></tr>';
        $supplement = $matrix(
            $row('MySQL Server, MySQL Cluster', '9.0', 'MySQL Server: 8.4.0-8.4.13, 26.10; MySQL Cluster: 8.0.0-8.0.49')
            .$row('MySQL Shell', '9.8', '8.4.15')
            .$row('MySQL Server', '8.9', '8.4.15')
        );
        $quarterly = $matrix($row('MySQL Server', '9.8', '9.7.0-9.7.3'));
        $check = $this->check(new Repository(new ArrayStore()), $index, $supplement, $quarterly);

        self::assertSame(['advisory' => 'https://www.oracle.com/security-alerts/cspunov2026.html#AppendixMSQL'], $check->getPatch('mysql', '8.4.13'));
        self::assertSame(['advisory' => 'https://www.oracle.com/security-alerts/cpuoct2026.html#AppendixMSQL'], $check->getPatch('mysql', '9.7.3'));
        self::assertSame([], $check->getPatch('mysql', '8.0.49'));
        self::assertSame([], $check->getPatch('mysql', '8.4.15'));
        self::assertSame([], $check->getPatch('mysql', '26.10.0.1'));
        self::assertNotEmpty($check->getPatch('mysql', '26.10.0'));
    }

    public function testMariadbUsesPublishedCriticalFixesInTheSameBranch(): void
    {
        $advisory = [
            'severity' => 'critical', 'ghsa_id' => 'GHSA-abcd-1234-abcd', 'withdrawn_at' => null,
            'vulnerabilities' => [['vulnerable_version_range' => '10.11.1-10.11.19, 11.4.13', 'patched_versions' => '10.11.20, 11.4.14']],
        ];
        $feed = json_encode([$advisory, array_replace($advisory, ['withdrawn_at' => '2026-12-10']), array_replace($advisory, ['severity' => 'high'])], \JSON_THROW_ON_ERROR);
        $check = $this->check(new Repository(new ArrayStore()), $feed);

        self::assertSame(['version' => '10.11.20', 'advisory' => 'https://github.com/MariaDB/server/security/advisories/GHSA-abcd-1234-abcd'], $check->getPatch('mariadb', '10.11.4'));
        self::assertSame('11.4.14', $check->getPatch('mariadb', '11.4.13')['version']);
        self::assertSame([], $check->getPatch('mariadb', '11.4.14'));
        self::assertSame([], $check->getPatch('mariadb', '11.4.12'));
        self::assertSame([], $check->getPatch('mariadb', '11.8.2'));
    }

    public function testPostgresqlUsesThePublishedCoreServerFixAndIgnoresClientUpdates(): void
    {
        $html = <<<'HTML'
            <table><thead><tr><th>Reference</th><th>Affected</th><th>Fixed</th><th>Component &amp; CVSS</th></tr></thead>
                <tbody>
                    <tr><td><a>CVE-2026-12345</a></td><td>17, 16</td><td>17.6, 16.10</td><td>core server<br><a>9.8</a></td></tr>
                    <tr><td><a>CVE-2026-12346</a></td><td>17</td><td>17.7</td><td>client<br><a>9.8</a></td></tr>
                    <tr><td><a>CVE-2026-12347</a></td><td>17</td><td>17.7</td><td>core server<br><a>8.9</a></td></tr>
                </tbody></table>
            HTML;
        $check = $this->check(new Repository(new ArrayStore()), $html);

        self::assertSame(['version' => '17.6', 'advisory' => 'https://www.postgresql.org/support/security/CVE-2026-12345/'], $check->getPatch('postgresql', '17.5'));
        self::assertSame([], $check->getPatch('postgresql', '17.6'));
        self::assertSame([], $check->getPatch('postgresql', '18.1'));
    }

    public function testInvalidFeedsAreReportedAsUnavailable(): void
    {
        $check = $this->check(new Repository(new ArrayStore()), '{}');

        self::assertNull($check->getPatch('mariadb', '11.4.13'));
        self::assertNull($check->getPatch('mariadb', '11.4'));
        self::assertNull($check->getPatch('mariadb', '11.4.13'));
    }

    private function check(Repository $cache, string ...$bodies): DatabaseCriticalUpdate
    {
        $responses = array_map(static fn (string $body) => new Response(200, [], $body), $bodies);

        return new DatabaseCriticalUpdate($cache, new Client(['handler' => HandlerStack::create(new MockHandler($responses))]));
    }
}
