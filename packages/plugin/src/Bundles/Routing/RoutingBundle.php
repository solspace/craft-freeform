<?php

namespace Solspace\Freeform\Bundles\Routing;

use Solspace\Freeform\Library\Bundles\FeatureBundle;

/**
 * Yii UrlManager Event::on removed.
 *
 * FREEFORM_NATIVE_CP / FREEFORM_NATIVE_API default on → every routes/cp|site file returns []
 * or is skipped (NATIVE_CP_COVERED_FILES). Rollback via FREEFORM_NATIVE_CP=0 /
 * FREEFORM_NATIVE_API=0 needs git restore of this UrlManager registrar + deleted Yii controllers.
 *
 * Site template root `freeform-embed` is registered via Freeform::$siteTemplateRoots → HasViews.
 * Route PHP files under routes/ are retained for rollback / inventory (never wiped).
 */
class RoutingBundle extends FeatureBundle
{
    public function __construct() {}
}
