<?php

namespace Solspace\Freeform\controllers\migrations;

use Solspace\Freeform\Bundles\Migrations\Notifications\NotificationsMigrator;
use Solspace\Freeform\controllers\BaseController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

class NotificationsController extends BaseController
{
    private NotificationsMigrator $migrator;

    public function __construct($id, $module, $config, NotificationsMigrator $migrator)
    {
        parent::__construct($id, $module, $config);

        $this->migrator = $migrator;
    }

    public function actionDbToFile(): Response
    {
        $this->requirePostRequest();
        $this->requireAcceptsJson();
        PermissionHelper::requirePermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);
        $settings = $this->getSettingsService()->getSettingsModel();
        if (!$settings->allowFileTemplateEdit || !AdvancedTwig::canEditSource($settings)) {
            throw new ForbiddenHttpException(Freeform::t('Creating file based notification templates is prohibited'));
        }

        $removeDbNotifications = (bool) \Craft::$app->request->post('removeDbNotifications');

        return $this->asJson(['success' => $this->migrator->migrate($removeDbNotifications)]);
    }
}
