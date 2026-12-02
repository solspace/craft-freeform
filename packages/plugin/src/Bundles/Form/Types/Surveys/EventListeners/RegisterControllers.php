<?php

namespace Solspace\Freeform\Bundles\Form\Types\Surveys\EventListeners;

use Solspace\Freeform\Library\Bundles\FeatureBundle;

/**
 * Pro-only Surveys Craft 6 controller for:
 * `Http\Controllers\Surveys\*` + `routes/cp.php`.
 * Yii Surveys controllers deleted; shell stays on AppShell when FREEFORM_NATIVE_CP on.
 */
class RegisterControllers extends FeatureBundle
{
    public function __construct() {}

    public static function isProOnly(): bool
    {
        return true;
    }
}
