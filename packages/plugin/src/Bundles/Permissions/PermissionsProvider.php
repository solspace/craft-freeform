<?php

namespace Solspace\Freeform\Bundles\Permissions;

use CraftCms\Cms\Edition;
use CraftCms\Cms\User\Elements\User;
use CraftCms\Cms\User\UserPermissions;

use function CraftCms\Cms\currentUserElement;

class PermissionsProvider
{
    public function getFirstPermissionId(string $name): ?int
    {
        $user = $this->getCurrentUser();
        if (!$user) {
            return null;
        }

        $name = strtolower($name);

        $permissionList = app(UserPermissions::class)->getPermissionsByUserId($user->id);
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
        return app()->runningInConsole();
    }

    public function getCurrentUser(): ?User
    {
        return currentUserElement();
    }

    public function permissionsEnabled(): bool
    {
        return Edition::Pro === Edition::get();
    }
}
