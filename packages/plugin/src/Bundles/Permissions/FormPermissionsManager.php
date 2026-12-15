<?php

namespace Solspace\Freeform\Bundles\Permissions;

use craft\records\UserPermission;
use craft\records\UserPermission_User;
use Solspace\Freeform\controllers\api\FormsController;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use yii\base\Event;

class FormPermissionsManager extends FeatureBundle
{
    public function __construct()
    {
        Event::on(
            FormsController::class,
            FormsController::EVENT_CREATE_FORM,
            [$this, 'managePermissionsForNewForm'],
        );
    }

    public function managePermissionsForNewForm(PersistFormEvent $event): void
    {
        $form = $event->getForm();
        if (!$form || PermissionHelper::isAdmin()) {
            return;
        }

        $user = \Craft::$app->user->getIdentity();

        $permissions = [];
        if (PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE_INDIVIDUAL)) {
            $permissions[] = Freeform::PERMISSION_FORMS_MANAGE;
        }

        if (PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_READ_INDIVIDUAL)) {
            $permissions[] = Freeform::PERMISSION_SUBMISSIONS_READ;
        }

        if (PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE_INDIVIDUAL)) {
            $permissions[] = Freeform::PERMISSION_SUBMISSIONS_MANAGE;
        }

        foreach ($permissions as $permissionName) {
            $name = strtolower($permissionName.':'.$form->getId());

            $permission = UserPermission::findOne(['name' => $name]);
            if (!$permission) {
                $permission = new UserPermission();
                $permission->name = $name;
                if (!$permission->save()) {
                    throw new \RuntimeException("Could not save form permission {$name}.");
                }
            }

            $assignment = ['userId' => $user->id, 'permissionId' => $permission->id];
            if (UserPermission_User::find()->where($assignment)->exists()) {
                continue;
            }

            $userPermission = new UserPermission_User($assignment);
            if (!$userPermission->save()) {
                throw new \RuntimeException("Could not assign form permission {$name}.");
            }
        }

        if ($permissions) {
            \Craft::$app->getUserPermissions()->reset();
        }
    }
}
