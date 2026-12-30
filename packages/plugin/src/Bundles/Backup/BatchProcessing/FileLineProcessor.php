<?php

namespace Solspace\Freeform\Bundles\Backup\BatchProcessing;

use Solspace\Freeform\Bundles\Backup\Import\JsonLineReader;

class FileLineProcessor implements BatchProcessInterface
{
    public function __construct(private string $filePath) {}

    public function batch(int $size): \Generator
    {
        $batch = [];
        $batchBytes = 0;
        foreach (JsonLineReader::read($this->filePath) as $line) {
            $batch[] = json_decode($line, true);
            $batchBytes += \strlen($line);

            if (\count($batch) >= $size || $batchBytes >= JsonLineReader::MAX_LINE_BYTES) {
                yield $batch;
                $batch = [];
                $batchBytes = 0;
            }
        }

        if (\count($batch)) {
            yield $batch;
        }
    }

    public function total(): int
    {
        return iterator_count(JsonLineReader::read($this->filePath));
    }
}
