<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\CraftSupportSchedule;
use yii\caching\ArrayCache;

#[CoversClass(CraftSupportSchedule::class)]
final class CraftSupportScheduleTest extends TestCase
{
    public function testReadsBothSupportTablesAndIgnoresCraftCommerce(): void
    {
        $html = <<<'HTML'
            <table><thead><tr><th>Major Version</th><th>Released On</th><th>Active Support Until</th><th>Security Support Until</th></tr></thead>
                <tbody>
                    <tr><td>Craft&nbsp;CMS&nbsp;5</td><td>26 Mar 2024</td><td>31 Dec 2030</td><td>31 Dec 2031</td></tr>
                    <tr><td>Craft Commerce 5</td><td>30 Apr 2024</td><td>31 Dec 2033</td><td>31 Dec 2034</td></tr>
                </tbody></table>
            <table><thead><tr><th>Major Version</th><th>Released On</th><th>Active Support Ended</th><th>Security Support Ended</th></tr></thead>
                <tbody><tr><td>Craft CMS 4</td><td>4 May 2022</td><td>30 Apr 2025</td><td>30 Apr 2026</td></tr></tbody></table>
            HTML;
        $cache = new ArrayCache();
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(200, [], $html),
            new Response(200, [], '<p>Temporarily unavailable</p>'),
        ]))]);
        $schedule = new CraftSupportSchedule($cache, $client);

        self::assertSame('active', $schedule->getStatus('5.12.6', '2030-12-31'));
        self::assertSame('security', $schedule->getStatus('5.12.6', '2031-01-01'));
        self::assertSame('unsupported', $schedule->getStatus('4.17.0', '2026-05-01'));
        self::assertNull($schedule->getStatus('6.0.0', '2031-01-01'));

        $cache->delete('freeform-craft-support-schedule-v1-refresh');
        self::assertSame('unsupported', $schedule->getStatus('5.12.6', '2032-01-01'));
    }
}
