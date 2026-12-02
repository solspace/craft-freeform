<?php

namespace Solspace\Freeform\Http\Controllers\Concerns;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Permission / edition gates shared by the native write endpoints.
 *
 * Native equivalents of Yii `PermissionHelper::requirePermission()` and
 * `BaseController::requireFormPermission()` that throw {@see AccessDeniedHttpException}.
 * Requires the using class to use {@see RespondsWithSerializedJson} for {@see self::apiErrorResponse()}.
 */
trait AuthorizesFreeformRequests
{
    /**
     * A user may act with the global permission or the nested per-form permission.
     */
    public static function isPermissionGranted(bool $hasGlobalPermission, bool $hasNestedPermission): bool
    {
        return $hasGlobalPermission || $hasNestedPermission;
    }

    protected function requireFreeformPermission(string $permission): void
    {
        if (!PermissionHelper::checkPermission($permission)) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }

    /**
     * @param null|int $id null / 0 checks the "new" slot (`{permission}:0`) like the Yii controllers
     */
    protected function requireFormPermission(?int $id = null, string $permission = Freeform::PERMISSION_FORMS_MANAGE): void
    {
        $granted = self::isPermissionGranted(
            PermissionHelper::checkPermission($permission),
            PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission($permission, $id ?? 0)),
        );

        if (!$granted) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }

    protected function requirePro(string $message = 'User is not permitted to perform this action'): void
    {
        if (!Freeform::getInstance()->isPro()) {
            throw new AccessDeniedHttpException($message);
        }
    }

    protected function requireLiteOrAbove(): void
    {
        if (Freeform::getInstance()->edition()->isBelow(Freeform::EDITION_LITE)) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }

    /**
     * Same body as Yii `BaseApiController::runAction()`: `{"errors": …}` with the exception's status.
     */
    protected function apiErrorResponse(ApiException $exception): Response
    {
        return $this->jsonPayload(['errors' => $exception->getErrors()->asArray()], $exception->getCode());
    }
}
