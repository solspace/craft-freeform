<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/**
 * Welcome shell + banner dismiss have native twins when FREEFORM_NATIVE_CP=1.
 */
$rules = [];

if (!NativeCpRoutes::isEnabled()) {
    $rules['freeform/banners/dismiss/demo'] = 'freeform/banners/dismiss-demo';
    $rules['freeform/welcome'] = 'freeform/app';
}

return $rules;
