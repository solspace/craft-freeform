<?php

namespace Solspace\Freeform\Services\Notifications;

use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class BuilderNotificationAccess
{
    public function __construct(
        private LimitedUserChecker $limitedUsers,
        private SettingsService $settings,
        private FormsService $forms,
    ) {}

    public function requireForm(int $formId, mixed $site, bool $creating): Form
    {
        PermissionHelper::requireFormManagePermission($formId);
        if (!$this->limitedUsers->can('notifications.tab')) {
            throw new AccessDeniedHttpException('User is not permitted to manage notifications for this form.');
        }

        $site ??= Sites::getCurrentSite()->handle;
        if (!\is_string($site) || '' === $site) {
            throw new BadRequestHttpException('Invalid site.');
        }
        if (!\in_array($site, SitesHelper::getEditableSiteHandles(), true)) {
            throw new AccessDeniedHttpException('User is not permitted to edit this site.');
        }

        $form = $this->forms->getFormById($formId, $site);
        if (!$form) {
            throw new NotFoundHttpException('Form not found.');
        }

        if ($creating) {
            $settings = $this->settings->getSettingsModel();
            if (!$settings->allowBuilderTemplateCreation || Settings::EMAIL_TEMPLATE_METHOD_GLOBAL === $settings->emailTemplateMethod) {
                throw new AccessDeniedHttpException('Form template creation is disabled.');
            }
        }

        return $form;
    }

    public static function requireId(mixed $value): int
    {
        if ((!\is_int($value) && !\is_string($value))
            || false === ($id = filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))) {
            throw new BadRequestHttpException('Invalid form or template ID.');
        }

        return $id;
    }
}
