<?php

namespace Solspace\Freeform\Services;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\Form\LayoutsService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;

/** Plain service base. */
class BaseService
{
    /** @param array|mixed $config Yii setComponents may pass config; ignored. */
    public function __construct($config = []) {}

    protected function getFormsService(): FormsService
    {
        return Freeform::getInstance()->forms();
    }

    protected function getFormGroupsService(): FormGroupsService
    {
        return Freeform::getInstance()->resolveService('formGroups', FormGroupsService::class);
    }

    protected function getFormLayoutsService(): LayoutsService
    {
        return Freeform::getInstance()->resolveService('formLayouts', LayoutsService::class);
    }

    protected function getSettingsService(): SettingsService
    {
        return Freeform::getInstance()->settings();
    }

    protected function getIntegrationsService(): IntegrationsService
    {
        return Freeform::getInstance()->resolveService('integrations', IntegrationsService::class);
    }
}
