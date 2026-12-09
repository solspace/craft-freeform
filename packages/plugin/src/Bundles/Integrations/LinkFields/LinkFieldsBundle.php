<?php

namespace Solspace\Freeform\Bundles\Integrations\LinkFields;

use CraftCms\Cms\Field\LinkTypes;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Integrations\ExternalIntegrations;
use Solspace\Freeform\Library\Integrations\Links\CraftFormLink;

/**
 * Craft Link registered via {@see LinkTypes}.
 * Hyper / Linkit — no register twin for those plugins yet
 * (restore from git if Hyper/Linkit APIs land).
 */
class LinkFieldsBundle extends FeatureBundle
{
    public function __construct()
    {
        $integrations = new ExternalIntegrations();
        if ($integrations->canRegister('craft-link')) {
            app(LinkTypes::class)->register(CraftFormLink::class);
        }
    }
}
