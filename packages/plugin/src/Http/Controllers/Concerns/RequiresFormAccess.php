<?php

namespace Solspace\Freeform\Http\Controllers\Concerns;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Api\FormGetOneController;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Per-form read gate for native builder GET endpoints.
 *
 * The legacy Yii `api/forms/*` sub-controllers (layout, fields, integrations, notifications, rules)
 * performed no permission check beyond CP access; the native ports require the same
 * `PERMISSION_FORMS_ACCESS` (global or nested per-form) that {@see FormGetOneController} uses.
 */
trait RequiresFormAccess
{
    /**
     * A user may read a form's builder data with the global permission or the nested per-form permission.
     */
    public static function isFormAccessGranted(bool $hasGlobalPermission, bool $hasFormPermission): bool
    {
        return $hasGlobalPermission || $hasFormPermission;
    }

    protected function requireFormAccess(int $formId): void
    {
        $permission = Freeform::PERMISSION_FORMS_ACCESS;

        $granted = self::isFormAccessGranted(
            PermissionHelper::checkPermission($permission),
            PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission($permission, $formId)),
        );

        if (!$granted) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }
}
