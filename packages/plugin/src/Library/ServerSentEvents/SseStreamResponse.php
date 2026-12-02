<?php

namespace Solspace\Freeform\Library\ServerSentEvents;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Builds Laravel/Symfony {@see StreamedResponse}s for Freeform's long-running event streams
 * (import / export). Replaces the legacy `exit`-terminated Yii actions.
 */
final class SseStreamResponse
{
    /**
     * @param \Closure(SSE): void $producer emits events; returning ends the stream (it must emit `exit` itself)
     */
    public static function create(\Closure $producer): StreamedResponse
    {
        $response = new StreamedResponse(static function () use ($producer): void {
            self::lift();

            while (ob_get_level() > 0) {
                @ob_end_clean();
            }

            $sse = new SSE(static function (string $frame): void {
                echo $frame;

                @ob_flush();
                @flush();
            });

            try {
                $producer($sse);
            } catch (\Throwable $exception) {
                foreach (self::failureEvents($exception) as [$event, $message]) {
                    $sse->message($event, $message);
                }
            }
        });

        foreach (SSE::headers() as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    /**
     * Frames emitted when a producer throws, so the client always receives a terminal `exit`.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function failureEvents(\Throwable $exception): array
    {
        return [
            ['err', $exception->getMessage()],
            ['exit', 'error'],
        ];
    }

    /**
     * Events for a stream that cannot start (invalid/expired token). `$legacyJson` keeps the export
     * stream's JSON-encoded error payload.
     *
     * @return list<array{0: string, 1: mixed}>
     */
    public static function invalidTokenEvents(string $message, string $exit, bool $legacyJson = false): array
    {
        return [
            ['err', $legacyJson ? json_encode([$message]) : $message],
            ['exit', $exit],
        ];
    }

    /** Equivalent of Craft's `maxPowerCaptain()` (unlimited time / memory) for long streams. */
    private static function lift(): void
    {
        if (\function_exists('CraftCms\Cms\maxPowerCaptain')) {
            \CraftCms\Cms\maxPowerCaptain();

            return;
        }

        @set_time_limit(0);
        @ini_set('memory_limit', '-1');
    }
}
