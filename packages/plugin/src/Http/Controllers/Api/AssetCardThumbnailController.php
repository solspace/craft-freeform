<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Asset\Elements\Asset;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\ElementHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Native Craft 6 CP endpoint — streams an asset for form card thumbnails.
 * Legacy Yii: `GET freeform/api/assets/thumb/card/<assetId>`.
 */
final class AssetCardThumbnailController
{
    public function __invoke(int $assetId): StreamedResponse
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        /** @var null|Asset $asset */
        $asset = Asset::find()->id($assetId)->one();
        $user = ElementHelper::currentUserElement();
        if (!$asset || !$user || !$asset->canView($user)) {
            abort(404, 'Asset not found');
        }

        $stream = $asset->getStream();

        return response()->stream(
            static function () use ($stream): void {
                fpassthru($stream);
                if (\is_resource($stream)) {
                    fclose($stream);
                }
            },
            200,
            ['Content-Type' => $asset->getMimeType() ?? 'application/octet-stream'],
        );
    }
}
