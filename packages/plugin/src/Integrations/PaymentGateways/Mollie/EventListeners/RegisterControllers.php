<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Mollie\EventListeners;

use Solspace\Freeform\Library\Bundles\FeatureBundle;

/**
 * Yii Mollie controllers remounted:
 * `Http\Controllers\Payments\Mollie\*` + `routes/web.php`.
 */
class RegisterControllers extends FeatureBundle
{
    public function __construct() {}
}
