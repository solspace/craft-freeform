<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/**
 * Forms CP shells + reset-spam-counter have native twins under NativeCpRoutes.
 * When native CP is off, duplicate/delete stubs reserve those segments ahead of the Yii catch-all.
 * FORMS_PATH_PATTERN already excludes them when FREEFORM_NATIVE_CP=1 — return [] then.
 */
$rules = [];

if (!NativeCpRoutes::isEnabled()) {
    $rules['freeform/forms/duplicate'] = 'freeform/forms/duplicate';
    $rules['freeform/forms/delete'] = 'freeform/forms/delete';
    $rules['freeform'] = 'freeform/settings/default-view';
    $rules['freeform/forms/reset-spam-counter'] = 'freeform/forms/reset-spam-counter';
    $rules['freeform/forms'] = 'freeform/app';
    $rules['freeform/forms/<id:.*>'] = 'freeform/app';
}

return $rules;
