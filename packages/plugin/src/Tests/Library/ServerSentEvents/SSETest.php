<?php

namespace Solspace\Freeform\Tests\Library\ServerSentEvents;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\ServerSentEvents\SSE;
use Solspace\Freeform\Library\ServerSentEvents\SseStreamResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[CoversClass(SSE::class)]
#[CoversClass(SseStreamResponse::class)]
class SSETest extends TestCase
{
    public function testFormatScalarMessage(): void
    {
        $this->assertSame("event: info\ndata: Collecting data\n\n", SSE::format('info', 'Collecting data'));
        $this->assertSame("event: progress\ndata: 1\n\n", SSE::format('progress', 1));
    }

    public function testFormatEncodesArraysAndObjectsAsJson(): void
    {
        $this->assertSame("event: err\ndata: [\"Invalid token\"]\n\n", SSE::format('err', ['Invalid token']));
        $this->assertSame("event: total\ndata: {\"a\":1}\n\n", SSE::format('total', (object) ['a' => 1]));
    }

    public function testNativeWriterReceivesOneFramePerMessageWithoutTouchingYii(): void
    {
        $frames = [];
        $sse = new SSE(static function (string $frame) use (&$frames): void {
            $frames[] = $frame;
        });

        $sse->message('info', 'Starting import');
        $sse->message('exit', 'done');

        $this->assertSame(
            ["event: info\ndata: Starting import\n\n", "event: exit\ndata: done\n\n"],
            $frames,
        );
    }

    public function testEventStreamHeaders(): void
    {
        $headers = SSE::headers();

        $this->assertSame('text/event-stream', $headers['Content-Type']);
        $this->assertSame('no-cache', $headers['Cache-Control']);
        $this->assertSame('no', $headers['X-Accel-Buffering']);
    }

    public function testFailureEventsAlwaysEndWithExit(): void
    {
        $this->assertSame(
            [['err', 'boom'], ['exit', 'error']],
            SseStreamResponse::failureEvents(new \RuntimeException('boom')),
        );
    }

    public function testInvalidTokenEvents(): void
    {
        $this->assertSame(
            [['err', 'Invalid or Expired token'], ['exit', 'Invalid token']],
            SseStreamResponse::invalidTokenEvents('Invalid or Expired token', 'Invalid token'),
        );

        // The export stream keeps its JSON-encoded error list.
        $this->assertSame(
            [['err', '["Invalid token"]'], ['exit', 'error']],
            SseStreamResponse::invalidTokenEvents('Invalid token', 'error', legacyJson: true),
        );
    }

    public function testCreateReturnsStreamedResponseWithEventStreamHeaders(): void
    {
        if (!class_exists(StreamedResponse::class)) {
            $this->markTestSkipped('symfony/http-foundation is not installed.');
        }

        $response = SseStreamResponse::create(static fn () => null);

        $this->assertSame('text/event-stream', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('no', $response->headers->get('X-Accel-Buffering'));
    }
}
