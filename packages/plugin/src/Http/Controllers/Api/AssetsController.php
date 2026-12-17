<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Support\Facades\Assets;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ParsesIdList;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\ElementHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;

/**
 * Native Craft 6 CP endpoint — assets by id.
 * Legacy Yii: `GET freeform/api/assets?ids=1,2`.
 */
final class AssetsController
{
    use ParsesIdList;
    use RespondsWithSerializedJson;

    public function __invoke(Request $request): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $ids = self::parseIdList($request->query('ids'));
        $user = ElementHelper::currentUserElement();
        $assets = null === $ids || !$user ? [] : array_values(array_filter(
            Asset::find()->id($ids)->all(),
            static fn (Asset $asset) => $asset->canView($user),
        ));

        return $this->serializedJson(array_map(
            static fn (Asset $asset) => [
                'id' => $asset->id,
                'uid' => $asset->uid,
                'title' => $asset->title,
                'filename' => $asset->filename,
                'url' => $asset->getUrl(),
                'editUrl' => $asset->getCpEditUrl(),
                'thumbUrl' => Assets::getThumbUrl($asset, 30, 20),
                'size' => $asset->size,
                'kind' => $asset->kind,
                'dateModified' => $asset->dateModified?->format('c'),
            ],
            $assets,
        ));
    }
}
