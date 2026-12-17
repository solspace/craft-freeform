<?php

namespace Solspace\Freeform\Bundles\Permissions;

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\Support\Facades\UserPermissions;
use CraftCms\Cms\Support\Query;
use CraftCms\Cms\User\Models\UserPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Solspace\Freeform\Events\Forms\CreatePersistFormEvent;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\PermissionHelper;

use function CraftCms\Cms\craftAuth;

/**
 * UserPermission model + DB pivot inserts.
 */
class FormPermissionsManager extends FeatureBundle
{
    public function __construct()
    {
        app(FreeformDispatcher::class)->listen(CreatePersistFormEvent::class, [$this, 'managePermissionsForNewForm']);
    }

    public function managePermissionsForNewForm(PersistFormEvent $event): void
    {
        $form = $event->getForm();
        if (!$form || PermissionHelper::isAdmin()) {
            return;
        }

        $user = craftAuth()->user();
        if (!$user) {
            return;
        }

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

            $permission = UserPermission::firstOrCreate(['name' => $name]);

            $now = Query::prepareDateForDb(now());
            DB::table(Table::USERPERMISSIONS_USERS)->insertOrIgnore([
                'permissionId' => $permission->id,
                'userId' => $user->id,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => (string) Str::uuid(),
            ]);
        }

        if ($permissions) {
            UserPermissions::reset();
        }
    }
}
