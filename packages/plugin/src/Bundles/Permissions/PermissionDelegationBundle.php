<?php

namespace Solspace\Freeform\Bundles\Permissions;

use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\Support\Facades\UserPermissions as UserPermissionsFacade;
use CraftCms\Cms\User\Events\UserPermissionsSaved;
use CraftCms\Cms\View\Enums\Position;
use CraftCms\Cms\View\Events\PageTemplateRendering;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as SoftEvent;
use Solspace\Freeform\Events\Forms\AfterDeleteEvent;
use Solspace\Freeform\Events\Forms\CreatePersistFormEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Wires the {@see PermissionDelegation} logic to Craft.
 *
 * Delegation is intentionally a per-user capability. When a user is granted the
 * delegate flag, their permissions are expanded into the concrete per-form set
 * so Craft will render and accept the "by Form" checkboxes when they edit
 * another user. When forms are added or removed, every delegate is re-synced so
 * the set stays current.
 *
 * The flag is deliberately ignored on user groups: group permissions live in
 * project config, so expanding a group would bloat it and turn every member
 * into an un-scopable delegate. Setting the flag on a group therefore has no
 * effect - it must be set on the individual users who should delegate.
 *
 * A small script is injected on the user permission screen that disables the
 * "by Form" branches while the flag is on. Disabled checkboxes are not
 * submitted, which means the delegate's per-form permissions come solely from
 * this expansion: turning the flag off releases the branches and the next save
 * retracts the expanded set automatically.
 */
class PermissionDelegationBundle extends FeatureBundle
{
    private static bool $isSyncing = false;

    public function __construct(private PermissionDelegation $delegation)
    {
        SoftEvent::listen(UserPermissionsSaved::class, [$this, 'handleUserPermissionsSave']);

        $dispatcher = app(FreeformDispatcher::class);
        $dispatcher->listen(CreatePersistFormEvent::class, [$this, 'handleFormStructureChange']);
        $dispatcher->listen(AfterDeleteEvent::class, [$this, 'handleFormStructureChange']);

        SoftEvent::listen(PageTemplateRendering::class, [$this, 'attachDelegationScript']);
    }

    public function handleUserPermissionsSave(UserPermissionsSaved $event): void
    {
        if (self::$isSyncing || !$this->delegation->hasDelegateFlag($event->permissions)) {
            return;
        }

        $this->syncUser($event->userId, $event->permissions);
    }

    public function handleFormStructureChange(): void
    {
        if (self::$isSyncing) {
            return;
        }

        foreach ($this->findDelegateUserIds() as $userId) {
            $this->syncUser($userId, $this->getUserLevelPermissions($userId));
        }
    }

    public function attachDelegationScript(PageTemplateRendering $event): void
    {
        if (app()->runningInConsole() || !request()->isCpRequest()) {
            return;
        }

        // The script self-gates: it does nothing unless a permissions form with
        // the delegate flag is present, so it is safe to attach on any CP page
        // rather than trying to match the (installation-specific) edit URLs.
        HtmlStack::js($this->getDelegationScript(), Position::BodyEnd, 'freeform-permission-delegation');
    }

    private function syncUser(int $userId, array $basePermissions): void
    {
        $expanded = $this->delegation->buildDelegatedPermissions(
            $basePermissions,
            $this->plugin()->forms->getAllFormIds()
        );

        if ($this->delegation->isSameSet($expanded, $basePermissions)) {
            return;
        }

        self::$isSyncing = true;

        try {
            UserPermissionsFacade::saveUserPermissions($userId, $expanded);
        } finally {
            self::$isSyncing = false;
        }
    }

    private function findDelegateUserIds(): array
    {
        return DB::table('userpermissions as p')
            ->join('userpermissions_users as pu', 'pu.permissionId', '=', 'p.id')
            ->where('p.name', strtolower(Freeform::PERMISSION_MANAGE_PERMISSIONS))
            ->pluck('pu.userId')
            ->all()
        ;
    }

    private function getUserLevelPermissions(int $userId): array
    {
        return DB::table('userpermissions as p')
            ->join('userpermissions_users as pu', 'pu.permissionId', '=', 'p.id')
            ->where('pu.userId', $userId)
            ->pluck('p.name')
            ->all()
        ;
    }

    private function getDelegationScript(): string
    {
        $flag = strtolower(Freeform::PERMISSION_MANAGE_PERMISSIONS);
        $branches = json_encode([
            strtolower(Freeform::PERMISSION_FORMS_MANAGE_INDIVIDUAL),
            strtolower(Freeform::PERMISSION_SUBMISSIONS_READ_INDIVIDUAL),
            strtolower(Freeform::PERMISSION_SUBMISSIONS_MANAGE_INDIVIDUAL),
        ]);

        return <<<JS
            (function () {
                var flagName = '{$flag}';
                var branchNames = {$branches};

                function ready(fn) {
                    if (document.readyState !== 'loading') {
                        fn();
                    } else {
                        document.addEventListener('DOMContentLoaded', fn);
                    }
                }

                ready(function () {
                    var checkboxes = Array.prototype.slice.call(
                        document.querySelectorAll('input[name="permissions[]"]')
                    );

                    var flag = checkboxes.filter(function (cb) {
                        return (cb.value || '').toLowerCase() === flagName;
                    })[0];

                    if (!flag) {
                        return;
                    }

                    // Delegation only takes effect per user, so leave the group
                    // permission screen untouched (the flag is a no-op there).
                    if (window.location.pathname.indexOf('settings/users/groups') !== -1) {
                        return;
                    }

                    var branchItems = branchNames.map(function (name) {
                        var branch = checkboxes.filter(function (cb) {
                            return (cb.value || '').toLowerCase() === name;
                        })[0];

                        return branch ? branch.closest('li') : null;
                    }).filter(Boolean);

                    function eachBranchCheckbox(callback) {
                        branchItems.forEach(function (item) {
                            Array.prototype.slice.call(
                                item.querySelectorAll('input[type="checkbox"]')
                            ).forEach(callback);
                        });
                    }

                    function apply(managed, clearWhenReleased) {
                        eachBranchCheckbox(function (cb) {
                            cb.disabled = managed;
                            if (managed) {
                                cb.checked = true;
                            } else if (clearWhenReleased) {
                                cb.checked = false;
                            }
                        });
                    }

                    if (flag.checked) {
                        apply(true, false);
                    }

                    flag.addEventListener('change', function () {
                        apply(flag.checked, true);
                    });
                });
            })();
            JS;
    }
}
