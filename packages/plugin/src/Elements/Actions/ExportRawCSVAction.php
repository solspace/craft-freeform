<?php

namespace Solspace\Freeform\Elements\Actions;

use Solspace\Freeform\Bundles\Export\Implementations\Csv\ExportRawCsv;
use Solspace\Freeform\Freeform;

class ExportRawCSVAction extends ExportCSVAction
{
    protected const EXPORT_TYPE = ExportRawCsv::TYPE;
    protected const TRIGGER_HANDLE = 'Freeform_ExportRawCSV';

    public function getTriggerLabel(): string
    {
        return Freeform::t('Export to raw CSV (for integrations)');
    }
}
