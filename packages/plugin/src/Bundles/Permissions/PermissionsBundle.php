<?php

namespace Solspace\Freeform\Bundles\Permissions;

use CraftCms\Cms\Edition;
use CraftCms\Cms\User\Data\Permission;
use CraftCms\Cms\User\Data\PermissionGroup;
use CraftCms\Cms\User\UserPermissions;
use Illuminate\Support\Collection;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\Eloquent\LimitedUsersRepository;
use Solspace\Freeform\Records\LimitedUsersRecord;
use Solspace\Freeform\Records\SoftLimitedUsersRecord;

/**
 * {@see UserPermissions::registerPermissionGroup()} with nested {@see Permission} tree.
 */
class PermissionsBundle extends FeatureBundle
{
    public function __construct()
    {
        // Gate: BundleLoader may resolve twice during boot /
        // Package discover — Craft 6 throws if handle already registered.
        try {
            app(UserPermissions::class)->registerPermissionGroup(
                'plugin:freeform',
                fn (): ?PermissionGroup => $this->permissionGroup(),
            );
        } catch (\InvalidArgumentException $e) {
            if (!str_contains($e->getMessage(), 'already registered')) {
                throw $e;
            }
        }
    }

    private function permissionGroup(): ?PermissionGroup
    {
        if (Edition::Solo === Edition::get()) {
            return null;
        }

        $forms = $this->plugin()->forms->getAllFormNames();

        $readPermissions = $managePermissions = $formPermissions = [];
        foreach ($forms as $id => $name) {
            $readKey = PermissionHelper::prepareNestedPermission(
                Freeform::PERMISSION_SUBMISSIONS_READ,
                $id
            );
            $manageKey = PermissionHelper::prepareNestedPermission(
                Freeform::PERMISSION_SUBMISSIONS_MANAGE,
                $id
            );
            $formPermissionName = PermissionHelper::prepareNestedPermission(
                Freeform::PERMISSION_FORMS_MANAGE,
                $id
            );

            $readPermissions[$readKey] = ['label' => $name];
            $managePermissions[$manageKey] = ['label' => $name];
            $formPermissions[$formPermissionName] = ['label' => $name];
        }

        $permissions = array_merge(
            $this->getSubmissionPermissions($readPermissions, $managePermissions),
            $this->getFormPermissions($formPermissions),
            $this->getAbPermissions(),
            $this->getIntegrationPermissions(),
            $this->getNotificationPermissions(),
            $this->getPdfTemplatePermissions(),
            $this->getExportPermissions(),
            $this->getSettingsPermissions(),
            $this->getLimitedUsersPermissions(),
            $this->getDelegationPermissions(),
        );

        return new PermissionGroup(
            handle: 'plugin:freeform',
            heading: $this->plugin()->name,
            permissions: $this->toPermissions($permissions),
        );
    }

    /**
     * @param array<string, array<string, mixed>> $tree
     *
     * @return Collection<int, Permission>
     */
    private function toPermissions(array $tree): Collection
    {
        return collect($tree)->map(
            fn (array $meta, string $key): Permission => new Permission(
                key: $key,
                label: (string) ($meta['label'] ?? $key),
                info: isset($meta['info']) ? (string) $meta['info'] : null,
                warning: isset($meta['warning']) ? (string) $meta['warning'] : null,
                nested: isset($meta['nested']) && \is_array($meta['nested'])
                    ? $this->toPermissions($meta['nested'])
                    : collect(),
            )
        )->values();
    }

    private function getSubmissionPermissions(array $readPermissions, array $managePermissions): array
    {
        return [
            Freeform::PERMISSION_SUBMISSIONS_ACCESS => [
                'label' => Freeform::t('Access Submissions'),
                'nested' => [
                    Freeform::PERMISSION_SUBMISSIONS_READ => [
                        'label' => Freeform::t('Read All Submissions'),
                        'info' => Freeform::t("If you'd like to give users access to read all forms' submissions, check off this checkbox. It will also override any selections in the 'Read Submissions by Form' settings. 'Manage' permissions will also override any 'Read' permissions."),
                    ],
                    Freeform::PERMISSION_SUBMISSIONS_READ_INDIVIDUAL => [
                        'label' => Freeform::t('Read Submissions by Form'),
                        'info' => Freeform::t("If you'd like to give users access to read only some forms' submissions, check off the ones here. These selections will be overridden by the 'Read All Submissions' checkbox. 'Manage' permissions will also override any 'Read' permissions."),
                        'nested' => $readPermissions,
                    ],
                    Freeform::PERMISSION_SUBMISSIONS_MANAGE => [
                        'label' => Freeform::t('Manage All Submissions'),
                        'info' => Freeform::t("If you'd like to give users access to manage all forms' submissions, check off this checkbox. It will also override any selections in the 'Manage Submissions by Form' settings. 'Manage' permissions will also override any 'Read' permissions."),
                    ],
                    Freeform::PERMISSION_SUBMISSIONS_MANAGE_INDIVIDUAL => [
                        'label' => Freeform::t('Manage Submissions by Form'),
                        'info' => Freeform::t("If you'd like to give users access to manage only some forms' submissions, check off the ones here. These selections will be overridden by the 'Manage All Submissions' checkbox. 'Manage' permissions will also override any 'Read' permissions."),
                        'nested' => $managePermissions,
                    ],
                    ...($this->plugin()->isPro() ? [
                        Freeform::PERMISSION_SUBMISSIONS_REPLY => ['label' => Freeform::t('Reply to submissions')],
                    ] : []),
                ],
            ],
        ];
    }

    private function getFormPermissions(array $formPermissions): array
    {
        return [
            Freeform::PERMISSION_FORMS_ACCESS => [
                'label' => Freeform::t('Access Forms'),
                'nested' => [
                    Freeform::PERMISSION_FORMS_CREATE => ['label' => Freeform::t('Create New Forms')],
                    Freeform::PERMISSION_FORMS_DELETE => ['label' => Freeform::t('Delete Forms')],
                    Freeform::PERMISSION_FORMS_MANAGE_HEADLESS_ACCESS => [
                        'label' => Freeform::t('Manage Headless Access'),
                        'info' => Freeform::t('Allow users to publish forms they manage through the public headless API.'),
                    ],
                    Freeform::PERMISSION_FORMS_MANAGE => [
                        'label' => Freeform::t('Manage All Forms'),
                        'info' => Freeform::t("If you'd like to give users access to all forms, check off this checkbox. It will also override any selections in the 'Manage Forms Individually' settings."),
                    ],
                    Freeform::PERMISSION_FORMS_MANAGE_INDIVIDUAL => [
                        'label' => Freeform::t('Manage Forms Individually'),
                        'info' => Freeform::t("If you'd like to give users access to only some forms, check off the ones here. These selections will be overridden by the 'Manage All Forms' checkbox."),
                        'nested' => $formPermissions,
                    ],
                ],
            ],
        ];
    }

    private function getAbPermissions(): array
    {
        return [
            Freeform::PERMISSION_AB_ACCESS => [
                'label' => Freeform::t('Access A/B Testing'),
                'nested' => [
                    Freeform::PERMISSION_AB_MANAGE => [
                        'label' => Freeform::t(
                            'Manage A/B Tests'
                        ),
                    ],
                ],
            ],
        ];
    }

    private function getIntegrationPermissions(): array
    {
        return [
            Freeform::PERMISSION_INTEGRATIONS_ACCESS => [
                'label' => Freeform::t('Access Integrations'),
                'nested' => [
                    Freeform::PERMISSION_INTEGRATIONS_MANAGE => [
                        'label' => Freeform::t(
                            'Manage Integrations'
                        ),
                    ],
                ],
            ],
        ];
    }

    private function getNotificationPermissions(): array
    {
        return [
            Freeform::PERMISSION_NOTIFICATIONS_ACCESS => [
                'label' => Freeform::t('Access Email Templates'),
                'nested' => [
                    Freeform::PERMISSION_NOTIFICATIONS_MANAGE => [
                        'label' => Freeform::t(
                            'Manage Email Templates'
                        ),
                    ],
                ],
            ],
        ];
    }

    private function getPdfTemplatePermissions(): array
    {
        return [
            Freeform::PERMISSION_PDF_TEMPLATES_ACCESS => [
                'label' => Freeform::t('Access PDF Templates'),
                'nested' => [
                    Freeform::PERMISSION_PDF_TEMPLATES_MANAGE => [
                        'label' => Freeform::t(
                            'Manage PDF Templates'
                        ),
                    ],
                ],
            ],
        ];
    }

    private function getExportPermissions(): array
    {
        return [
            Freeform::PERMISSION_ACCESS_QUICK_EXPORT => ['label' => Freeform::t('Access Quick Exporting')],
            Freeform::PERMISSION_EXPORT_PROFILES_ACCESS => [
                'label' => Freeform::t('Access Export Profiles'),
                'nested' => [
                    Freeform::PERMISSION_EXPORT_PROFILES_MANAGE => [
                        'label' => Freeform::t(
                            'Manage Export Profiles'
                        ),
                    ],
                ],
            ],
            Freeform::PERMISSION_EXPORT_NOTIFICATIONS_ACCESS => [
                'label' => Freeform::t('Access Export Notifications'),
                'nested' => [
                    Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE => [
                        'label' => Freeform::t(
                            'Manage Export Notifications'
                        ),
                    ],
                ],
            ],
            Freeform::PERMISSION_EXPORT_DATA_UTILITY_ACCESS => ['label' => Freeform::t('Access Import/Export Data Utility')],
        ];
    }

    private function getSettingsPermissions(): array
    {
        return [
            Freeform::PERMISSION_ACTIVITY_ACCESS => [
                'label' => Freeform::t('Access Activity'),
                'info' => Freeform::t('View site-wide operational activity and form/submission IDs. Submission content still requires its own permissions.'),
                'nested' => [Freeform::PERMISSION_ACTIVITY_MANAGE => ['label' => Freeform::t('Clear Activity')]],
            ],
            Freeform::PERMISSION_SETTINGS_ACCESS => ['label' => Freeform::t('Access Settings')],
        ];
    }

    private function getLimitedUsersPermissions(): array
    {
        if (LimitedUsersRecord::softAvailable()) {
            $records = SoftLimitedUsersRecord::find()->all();
        } else {
            [$resolved, $rows] = LimitedUsersRepository::gate()->attempt(
                static fn (LimitedUsersRepository $repository): array => $repository->allRows(),
                __METHOD__,
            );
            if ($resolved) {
                $records = array_map(LimitedUsersRecord::fromRow(...), $rows);
            } else {
                $records = LimitedUsersRecord::find()->all();
            }
        }

        if (empty($records)) {
            return [];
        }

        $permissions = [];
        foreach ($records as $record) {
            $handle = PermissionHelper::prepareNestedPermission(
                Freeform::PERMISSION_LIMITED_USERS,
                $record->id
            );
            $permissions[$handle] = ['label' => $record->name];
        }

        return [
            Freeform::PERMISSION_LIMITED_USERS => [
                'label' => Freeform::t('Limited Users'),
                'info' => Freeform::t('Enable limited users functionality.'),
                'nested' => $permissions,
            ],
        ];
    }

    /**
     * When a non-admin is granted the dedicated "Manage User Permissions" capability, expand it into the concrete
     * per-form permission strings so Craft will both render and accept per-form delegation for that user/group.
     */
    private function getDelegationPermissions(): array
    {
        return [
            Freeform::PERMISSION_MANAGE_PERMISSIONS => [
                'label' => Freeform::t('Allow Assigning Permissions to Other Users'),
                'info' => Freeform::t("Lets a non-admin user hand out form and submission permissions to other users (the 'by Form' checkboxes on another user's Permissions screen). Craft only lets someone assign a permission they hold themselves, so enabling this automatically grants this user access to every form and its submissions, both existing forms and any added later. Because of that, a user with this enabled effectively has access to all forms and cannot be limited to a subset."),
                'warning' => Freeform::t('This capability only takes effect on individual users. Assigning it to a user group has no effect - enable it on each user who should be able to hand out form access.'),
            ],
        ];
    }
}
