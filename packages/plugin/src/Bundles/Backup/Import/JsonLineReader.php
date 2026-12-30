<?php

namespace Solspace\Freeform\Bundles\Backup\Import;

class JsonLineReader
{
    public const MAX_LINE_BYTES = 4 * 1024 * 1024;

    public static function read(string $path): \Generator
    {
        $file = @fopen($path, 'r');
        if (false === $file) {
            throw new \RuntimeException('Could not read import file: '.basename($path));
        }

        try {
            $lineNumber = 0;
            // fgets reads at most length - 1 bytes. Allow room for a CRLF terminator.
            while (false !== ($line = fgets($file, self::MAX_LINE_BYTES + 3))) {
                ++$lineNumber;
                $lineBytes = \strlen($line);
                if (str_ends_with($line, "\n")) {
                    $lineBytes -= str_ends_with($line, "\r\n") ? 2 : 1;
                }
                if ($lineBytes > self::MAX_LINE_BYTES) {
                    throw new \RuntimeException(\sprintf('Line %d in %s exceeds the 4 MiB import limit.', $lineNumber, basename($path)));
                }

                yield $line;
            }

            if (!feof($file)) {
                throw new \RuntimeException('Could not read import file: '.basename($path));
            }
        } finally {
            fclose($file);
        }
    }
}
