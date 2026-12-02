<?php

namespace Solspace\Freeform\Http\Controllers\Backup;

use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Services\ExportService;

/**
 * Native Craft 6 CP endpoint — import/export sidebar navigation.
 * Legacy Yii: `GET freeform/api/import-export/navigation`
 * (`Bundles\Backup\Controllers\ImportExportController::actionNavigation()`).
 *
 * No gate beyond CP access, as legacy: {@see ExportService::getNavigation()} filters the items by permission.
 * Dependencies: `PermissionHelper` and `Craft app->plugins` (Express Forms / Formie detection).
 */
final class ImportExportNavigationController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly ExportService $export,
    ) {}

    public function __invoke(): Response
    {
        return $this->serializedJson($this->export->getNavigation());
    }
}
