<?php

namespace Solspace\Freeform\Bundles\Permissions;

use CraftCms\Cms\Edition;
use CraftCms\Cms\Support\Facades\UserPermissions;
use CraftCms\Cms\User\Elements\User;
use Solspace\Freeform\Library\Helpers\PermissionHelper;

use function CraftCms\Cms\craftAuth;

class PermissionsProvider
{
    public function getFirstPermissionId(string $name): ?int
    {
        $user = $this->getCurrentUser();
        if (!$user) {
            return null;
        }

        $name = strtolower($name);

        $permissionList = UserPermissions::getPermissionsByUserId($user->getId())->all();
        foreach ($permissionList as $permission) {
            if (str_starts_with($permission, $name)) {
                if (!str_contains($permission, ':')) {
                    continue;
                }

                [, $permissionId] = explode(':', $permission);

                return (int) $permissionId;
            }
        }

        return null;
    }

    public function isConsole(): bool
    {
        return PermissionHelper::isConsole();
    }

    public function getCurrentUser(): ?User
    {
        // The Craft 6 guard returns the Eloquent user model; Freeform still works with the user element.
        return craftAuth()->user()?->asElement();
    }

    public function permissionsEnabled(): bool
    {
        return Edition::Pro === Edition::get();
    }
}
