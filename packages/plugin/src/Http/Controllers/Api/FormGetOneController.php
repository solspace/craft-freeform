<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Transformers\Builder\Form\FormTransformer;
use Solspace\Freeform\controllers\api\FormsController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoint — single form.
 *
 * `GET freeform/api/native/forms/{id}` mirrors Yii
 * {@see FormsController::getOne()} (`GET freeform/api/forms/{id}`):
 * same per-form `PERMISSION_FORMS_ACCESS` check, same {@see FormTransformer::transform()} payload,
 * same serializer context.
 *
 * Differences / Dependencies: permission checks go through {@see PermissionHelper}
 * (reads `Craft app->getUser()`); a denied request throws a Symfony 403 instead of the Yii one.
 */
final class FormGetOneController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
        private readonly FormTransformer $transformer,
    ) {}

    public function __invoke(int $id): Response
    {
        PermissionHelper::requireFormManagePermission($id);

        $form = $this->forms->getFormById($id);
        if (!$form) {
            throw new NotFoundHttpException("Form with ID {$id} not found");
        }

        return $this->serializedJson($this->transformer->transform($form));
    }

    /**
     * A user may read a form with the global permission or the nested per-form permission.
     */
    public static function isAccessGranted(bool $hasGlobalPermission, bool $hasFormPermission): bool
    {
        return $hasGlobalPermission || $hasFormPermission;
    }

    private static function requireFormAccess(int $id): void
    {
        $permission = Freeform::PERMISSION_FORMS_ACCESS;

        $granted = self::isAccessGranted(
            PermissionHelper::checkPermission($permission),
            PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission($permission, $id)),
        );

        if (!$granted) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }
}
