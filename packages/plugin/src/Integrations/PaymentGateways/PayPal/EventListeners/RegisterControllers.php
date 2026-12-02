<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\PayPal\EventListeners;

use Solspace\Freeform\Library\Bundles\FeatureBundle;

/**
 * Yii PayPal controllers remounted:
 * `Http\Controllers\Payments\PayPal\OrdersController` + `routes/web.php`.
 */
class RegisterControllers extends FeatureBundle
{
    public function __construct() {}
}
