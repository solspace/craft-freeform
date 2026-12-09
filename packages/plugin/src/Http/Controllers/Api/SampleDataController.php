<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\SampleDataService;

/**
 * Native Craft 6 CP endpoint — sample data generator catalog.
 * Legacy Yii: `GET freeform/api/sample-data?siteId=…`.
 */
final class SampleDataController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly SampleDataService $sampleData,
    ) {}

    public function __invoke(Request $request): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $siteId = (int) $request->query('siteId');
        $site = Sites::getSiteById($siteId);
        $locale = $site?->language ?? app()->getLocale();

        return $this->serializedJson($this->sampleData->getCatalog($locale));
    }
}
