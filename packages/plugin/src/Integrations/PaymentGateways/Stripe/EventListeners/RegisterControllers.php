<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe\EventListeners;

use Solspace\Freeform\Library\Bundles\FeatureBundle;

/**
 * Yii Stripe controllers remounted:
 * `Http\Controllers\Payments\Stripe\*` + `routes/web.php` / `routes/cp.php`.
 */
class RegisterControllers extends FeatureBundle
{
    public function __construct() {}
}
