<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Helpers\OverviewCardHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class OverviewController
{
    use RendersCpTemplates;

    public function __invoke(): Response
    {
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS)
            && !PermissionHelper::checkPermission(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_ACCESS)
            && !PermissionHelper::checkPermission(Freeform::PERMISSION_EXPORT_DATA_UTILITY_ACCESS)
        ) {
            throw new AccessDeniedHttpException();
        }

        $freeform = Freeform::getInstance();
        $overview = OverviewCardHelper::groupByAccess($freeform->export->getOverviewCards(), $freeform->edition());

        return $this->renderCpTemplate('freeform/export/index', $overview);
    }
}
