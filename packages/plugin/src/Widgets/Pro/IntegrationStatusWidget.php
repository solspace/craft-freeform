<?php

namespace Solspace\Freeform\Widgets\Pro;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Resources\Bundles\Widgets\Dashboard\IntegrationStatusBundle;
use Solspace\Freeform\Services\Integrations\IntegrationStatusService;
use Solspace\Freeform\Widgets\AbstractWidget;
use Solspace\Freeform\Widgets\ExtraWidgetInterface;
use Solspace\Freeform\Widgets\FormDashboardOnlyWidgetInterface;

class IntegrationStatusWidget extends AbstractWidget implements ExtraWidgetInterface, FormDashboardOnlyWidgetInterface
{
    public ?string $title = null;

    public static function displayName(): string
    {
        return Freeform::t('Integration Status');
    }

    public static function icon(): ?string
    {
        return '@freeform/icon-mask.svg';
    }

    public function settingsAttributes(): array
    {
        return ['title'];
    }

    public function rules(): array
    {
        return [['title', 'string', 'max' => 100]];
    }

    public function getBodyHtml(): string
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $view = \Craft::$app->getView();
        $view->registerAssetBundle(IntegrationStatusBundle::class);

        return $view->renderTemplate('freeform/_widgets/integration-status/body', [
            'status' => (new IntegrationStatusService())->getWidgetStatus(),
        ]);
    }
}
