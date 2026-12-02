<?php

namespace Solspace\Freeform\Library\ServerSentEvents;

class SSE
{
    /** @var ?callable(string): void */
    private $writer;

    /**
     * @param null|callable(string): void $writer
     */
    public function __construct(?callable $writer = null)
    {
        $this->writer = $writer;
        if (null !== $this->writer) {
            return;
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        foreach (self::headers() as $name => $value) {
            header("{$name}: {$value}");
        }
        header('Connection: keep-alive');
    }

    /**
     * @return array<string, string>
     */
    public static function headers(): array
    {
        return [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ];
    }

    public static function format(string $event, mixed $message): string
    {
        if (\is_array($message) || \is_object($message)) {
            $message = json_encode($message);
        }

        return "event: {$event}\ndata: {$message}\n\n";
    }

    public function message(string $event, mixed $message): void
    {
        $frame = self::format($event, $message);
        if (null !== $this->writer) {
            ($this->writer)($frame);

            return;
        }

        echo $frame;

        @ob_flush();
        @flush();
    }

    public function isAborted(): bool
    {
        return connection_aborted();
    }
}
