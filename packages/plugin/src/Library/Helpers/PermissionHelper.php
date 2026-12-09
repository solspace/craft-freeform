<?php

namespace Solspace\Freeform\Library\Helpers;

use CraftCms\Cms\Edition;
use CraftCms\Cms\Support\Facades\UserPermissions;
use Solspace\Freeform\Freeform;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

use function CraftCms\Cms\craftAuth;

class PermissionHelper
{
    private static bool $authenticatedUserContext = false;
    private static ?array $authenticatedPermissions = null;

    /** Queue jobs acting for a real user must not inherit the CLI administrator shortcut. */
    public static function asAuthenticatedUser(callable $callback, ?array $permissions = null): mixed
    {
        $previous = self::$authenticatedUserContext;
        $previousPermissions = self::$authenticatedPermissions;
        self::$authenticatedUserContext = true;
        self::$authenticatedPermissions = $permissions;

        try {
            return $callback();
        } finally {
            self::$authenticatedUserContext = $previous;
            self::$authenticatedPermissions = $previousPermissions;
        }
    }

    /**
     * Checks a given permission for the currently logged-in user.
     *
     * @param bool $checkForNested - see nested permissions for matching permission name root
     */
    public static function checkPermission(string $permissionName, bool $checkForNested = false): bool
    {
        if (self::isAdmin()) {
            return true;
        }

        $user = craftAuth()->user();
        $permissionName = strtolower($permissionName);

        if (self::$authenticatedUserContext && null !== self::$authenticatedPermissions) {
            foreach (self::$authenticatedPermissions as $permission) {
                if ($checkForNested ? str_starts_with($permission, $permissionName) : $permission === $permissionName) {
                    return true;
                }
            }

            return false;
        }

        if (!$user || !self::permissionsEnabled()) {
            return false;
        }

        if ($checkForNested) {
            if (!$user->id) {
                return false;
            }

            $permissionList = UserPermissions::getPermissionsByUserId($user->id)->all();
            foreach ($permissionList as $permission) {
                if (str_starts_with($permission, $permissionName)) {
                    return true;
                }
            }
        }

        return $user->can($permissionName);
    }

    /**
     * @throws AccessDeniedHttpException
     */
    public static function requirePermission(string $permissionName): void
    {
        if (self::isAdmin()) {
            return;
        }

        $user = craftAuth()->user();
        $permissionName = strtolower($permissionName);

        if (!$user || !$user->can($permissionName)) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }

    public static function requireFormManagePermission(int $formId): void
    {
        self::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $permission = Freeform::PERMISSION_FORMS_MANAGE;
        if (!self::checkPermission($permission) && !self::checkPermission(self::prepareNestedPermission($permission, $formId))) {
            throw new AccessDeniedHttpException('User is not permitted to manage this form.');
        }
    }

    /**
     * Fetches all nested allowed permission IDs from a nested permission set.
     */
    public static function getNestedPermissionIds(string $permissionName): array
    {
        $isAdmin = self::isAdmin();
        $allFormIds = Freeform::getInstance()->forms->getAllFormIds();
        if ($isAdmin) {
            return $allFormIds;
        }

        $user = craftAuth()->user();
        $permissionName = strtolower($permissionName);
        $idList = [];

        if ($user && self::permissionsEnabled()) {
            if (!$user->id) {
                return [];
            }

            $permissionList = UserPermissions::getPermissionsByUserId($user->id)->all();
            foreach ($permissionList as $permission) {
                if (str_starts_with($permission, $permissionName)) {
                    if (!str_contains($permission, ':')) {
                        continue;
                    }

                    [$name, $id] = explode(':', $permission);

                    $idList[] = $id;
                }
            }

            return $idList;
        }

        return [];
    }

    /**
     * Combines a nested permission with ID.
     */
    public static function prepareNestedPermission(string $permissionName, int|string $id): string
    {
        return $permissionName.':'.$id;
    }

    /**
     * Returns true if the currently logged-in user is an admin.
     */
    public static function isAdmin(): bool
    {
        if (self::isConsole()) {
            return true;
        }

        return craftAuth()->user()?->isAdmin() ?? false;
    }

    public static function isConsole(): bool
    {
        return !self::$authenticatedUserContext && app()->runningInConsole();
    }

    private static function permissionsEnabled(): bool
    {
        return Edition::Solo !== Edition::get();
    }
}
