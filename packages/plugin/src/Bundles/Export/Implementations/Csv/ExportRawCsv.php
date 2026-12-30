<?php

namespace Solspace\Freeform\Bundles\Export\Implementations\Csv;

class ExportRawCsv extends ExportCsv
{
    public const TYPE = 'csv-raw';

    public static function getLabel(): string
    {
        return 'Raw CSV (for integrations)';
    }

    protected function writeToFile($resource, array $values): void
    {
        fputcsv($resource, $values, escape: '\\');
    }
}
