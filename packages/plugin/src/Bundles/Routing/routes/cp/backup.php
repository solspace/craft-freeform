<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/**
 * Craft 6 controller for: `Http\Controllers\Backup\*` + `routes/cp.php`.
 * Yii Backup Controllers deleted. Shells gated by FREEFORM_NATIVE_CP.
 */
$rules = [];

if (!NativeCpRoutes::isEnabled()) {
    $rules['freeform/import/forms'] = 'freeform/app';
    $rules['freeform/import/express-forms'] = 'freeform/app';
    $rules['freeform/import/formie/v3'] = 'freeform/app';
    $rules['freeform/export/forms'] = 'freeform/app';
}

return $rules;
