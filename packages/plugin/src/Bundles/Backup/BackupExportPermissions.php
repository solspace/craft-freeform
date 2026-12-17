<?php

namespace Solspace\Freeform\Bundles\Backup;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Records\FormRecord;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class BackupExportPermissions
{
    private const EXPORT_PERMISSIONS = [
        'settings' => null,
        'limitedUsers' => null,
        'favorites' => Freeform::PERMISSION_FORMS_MANAGE,
        'formGroups' => Freeform::PERMISSION_FORMS_MANAGE,
        'integrations' => Freeform::PERMISSION_INTEGRATIONS_MANAGE,
        'notification' => Freeform::PERMISSION_NOTIFICATIONS_ACCESS,
        'wrapper' => Freeform::PERMISSION_NOTIFICATIONS_ACCESS,
        'pdf' => Freeform::PERMISSION_PDF_TEMPLATES_ACCESS,
        'formatting' => null,
        'success' => null,
    ];

    public static function canExport(string $section): bool
    {
        $permission = self::EXPORT_PERMISSIONS[$section];

        return null === $permission ? PermissionHelper::isAdmin() : PermissionHelper::checkPermission($permission);
    }

    public static function getFormUids(bool $submissions): array
    {
        $forms = Freeform::getInstance()->forms;
        $ids = $submissions ? $forms->getAllowedReadFormIds() : $forms->getAllowedFormIds();

        return FormRecord::find()->select('uid')->where(['id' => $ids])->column();
    }

    public static function requireExportAccess(array $options): void
    {
        foreach (['forms' => false, 'formSubmissions' => true] as $section => $submissions) {
            $selection = $options[$section] ?? [];
            if (!$selection) {
                continue;
            }

            $permitted = self::getFormUids($submissions);
            foreach ((array) $selection as $uid) {
                if (!\in_array($uid, $permitted, true)) {
                    throw new AccessDeniedHttpException('You do not have permission to export this form or its submissions.');
                }
            }
        }

        $templates = $options['templates'] ?? [];
        foreach (array_keys(self::EXPORT_PERMISSIONS) as $section) {
            if ((!empty($options[$section]) || !empty($templates[$section])) && !self::canExport($section)) {
                throw new AccessDeniedHttpException('You do not have permission to export all the selected data.');
            }
        }
    }
}
