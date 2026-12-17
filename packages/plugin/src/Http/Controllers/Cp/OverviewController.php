<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Cp\Data\ActionItem;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Nodes\TemplateContent;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\View\TemplateMode;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\OverviewCardHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\FormMergeService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

use function CraftCms\Cms\template;

final class OverviewController
{
    public function __invoke(): CpScreenResponse
    {
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS)
            && !PermissionHelper::checkPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_ACCESS)
            && !PermissionHelper::checkPermission(Freeform::PERMISSION_DATA_EXPORT)
            && !PermissionHelper::checkPermission(Freeform::PERMISSION_DATA_IMPORT)
            && !FormMergeService::canAccess()
        ) {
            throw new AccessDeniedHttpException();
        }

        $freeform = Freeform::getInstance();
        $title = Freeform::t('Import / Export');
        $overview = OverviewCardHelper::groupByAccess($freeform->export->getOverviewCards(), $freeform->edition());

        $content = template('freeform/_components/native-overview-search', $overview + [
            'label' => Freeform::t('Search import / export'),
            'placeholder' => Freeform::t('Search import / export…'),
            'emptyMessage' => Freeform::t('No import / export utilities match your search.'),
        ], TemplateMode::Cp);

        return new CpScreenResponse()
            ->title($title)
            ->selectedSubnavItem('export')
            ->crumbs([
                new ActionItem()->label($freeform->name)->href(Url::cpUrl('freeform')),
                new ActionItem()->label($title),
            ])
            ->ui(
                Ui::make([TemplateContent::make('freeform-export-overview', $content)->trusted()]),
                props: ['contentMaxWidth' => false],
            )
        ;
    }
}
