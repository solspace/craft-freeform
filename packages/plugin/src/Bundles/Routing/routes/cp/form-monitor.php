<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/**
 * Craft 6 controller for: `Http\Controllers\FormMonitor\FormMonitorController` + `routes/cp.php`.
 * Yii FormMonitorController deleted. Shells gated by FREEFORM_NATIVE_CP.
 */
$rules = [];

if (!NativeCpRoutes::isEnabled()) {
    $rules['freeform/form-monitor'] = 'freeform/app';
    $rules['freeform/form-monitor/<id:\d+>/tests'] = 'freeform/app';
}

return $rules;
