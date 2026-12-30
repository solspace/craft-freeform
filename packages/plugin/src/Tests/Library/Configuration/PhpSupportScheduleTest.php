<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\PhpSupportSchedule;
use yii\caching\ArrayCache;

/**
 * @coversNothing
 */
final class PhpSupportScheduleTest extends TestCase
{
    public function testOnlyShowsActiveSupportThroughThePublishedDate(): void
    {
        $schedule = $this->schedule(new ArrayCache(), new Response(200, [], self::html()));

        self::assertTrue($schedule->isActive('9.1.4', '2031-12-31'));
        self::assertFalse($schedule->isActive('9.1.4', '2032-01-01'));
        self::assertFalse($schedule->isActive('9.2.0', '2031-12-31'));
    }

    public function testUsesLastValidScheduleWhenPhpNetChangesTheTable(): void
    {
        $cache = new ArrayCache();
        $changed = str_replace('Active Support Until', 'Different heading', self::html());
        $schedule = $this->schedule($cache, new Response(200, [], self::html()), new Response(200, [], $changed));

        self::assertTrue($schedule->isActive('9.1.4', '2031-12-31'));
        $cache->delete('freeform-php-support-schedule-v1-refresh');
        self::assertTrue($schedule->isActive('9.1.4', '2031-12-31'));
        self::assertFalse($schedule->isActive('9.1.4', '2032-01-01'));
    }

    public function testDistinguishesActiveSecurityOnlyAndEndedSupport(): void
    {
        $ended = '<table><thead><tr><th>Branch</th><th>Date</th><th>Last Release</th></tr></thead><tbody><tr><td>8.1</td><td>31 Dec 2025</td><td>8.1.34</td></tr></tbody></table>';
        $schedule = $this->schedule(new ArrayCache(), new Response(200, [], self::html()), new Response(200, [], $ended));

        self::assertSame('active', $schedule->getStatus('9.1.4', '2031-12-31'));
        self::assertSame('security', $schedule->getStatus('9.1.4', '2032-01-01'));
        self::assertSame('unsupported', $schedule->getStatus('9.1.4', '2034-01-01'));
        self::assertSame('unsupported', $schedule->getStatus('8.1.34', '2034-01-01'));
        self::assertNull($schedule->getStatus('10.0.0', '2034-01-01'));
    }

    private function schedule(ArrayCache $cache, Response ...$responses): PhpSupportSchedule
    {
        return new PhpSupportSchedule($cache, new Client(['handler' => HandlerStack::create(new MockHandler($responses))]));
    }

    private static function html(): string
    {
        return <<<'HTML'
            <table>
                <thead><tr><th>Branch</th><th colspan="2">Active Support Until</th><th>Security Support Until</th></tr></thead>
                <tbody><tr><td>9.1</td><td>31 Dec 2031</td><td></td><td>31 Dec 2033</td></tr></tbody>
            </table>
            HTML;
    }
}
