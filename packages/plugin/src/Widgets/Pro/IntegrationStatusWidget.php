<?php

namespace Solspace\Freeform\Widgets\Pro;

use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Library\Resources\Widgets\IntegrationStatusLegacyAsset;
use Solspace\Freeform\Services\Integrations\IntegrationStatusService;
use Solspace\Freeform\Widgets\AbstractWidget;
use Solspace\Freeform\Widgets\ExtraWidgetInterface;
use Solspace\Freeform\Widgets\FormDashboardOnlyWidgetInterface;

use function CraftCms\Cms\template;

class IntegrationStatusWidget extends AbstractWidget implements ExtraWidgetInterface, FormDashboardOnlyWidgetInterface
{
    public ?string $title = null;

    public static function displayName(): string
    {
        return Freeform::t('Integration Status');
    }

    public static function icon(): ?string
    {
        return Freeform::getInstance()->getControlPanelIcon();
    }

    public function settingsAttributes(): array
    {
        return ['title'];
    }

    public function getRules(): array
    {
        return ['title' => ['nullable', 'string', 'max:100']];
    }

    public function settingsUi(UiContext $context = new UiContext()): Ui
    {
        return Ui::make([
            Field::make(Freeform::t('Title'))->control(
                Text::make('title')->value((string) $this->title)->maxLength(100),
            ),
        ]);
    }

    protected function renderBodyHtml(): string
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        SoftAssetRegistrar::register(IntegrationStatusLegacyAsset::class);

        return template('freeform/_widgets/integration-status/body', [
            'status' => app(IntegrationStatusService::class)->getWidgetStatus(),
        ]);
    }
}
