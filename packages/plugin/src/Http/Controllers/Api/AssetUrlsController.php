<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Asset\Elements\Asset;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ParsesIdList;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\ElementHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\FilesService;

/**
 * Native Craft 6 CP endpoint — asset id => title/src map.
 * Legacy Yii: `GET freeform/api/assets/urls?ids=1,2&transform=…`.
 */
final class AssetUrlsController
{
    use ParsesIdList;
    use RespondsWithSerializedJson;

    public function __invoke(Request $request): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $ids = self::parseIdList($request->query('ids'));
        if (null === $ids) {
            return $this->serializedJson([]);
        }

        $transform = $request->query('transform');
        $assets = Asset::find()->id($ids)->all();

        $user = ElementHelper::currentUserElement();
        $urls = [];
        foreach ($assets as $asset) {
            if (!$user || !$asset->canView($user)) {
                continue;
            }

            $urls[$asset->id] = [
                'title' => $asset->title,
                'src' => FilesService::getAssetUrl($asset, $transform),
            ];
        }

        return $this->serializedJson($urls);
    }
}
