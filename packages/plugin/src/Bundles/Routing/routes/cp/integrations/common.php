<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/**
 * Integrations React shells + OAuth authorize remounted under NativeCpRoutes.
 * Yii authorize controller deleted — FREEFORM_NATIVE_CP=0 needs git restore for authorize.
 */
$rules = [];

if (!NativeCpRoutes::isEnabled()) {
    $rules['freeform/integrations'] = 'freeform/app';
    $rules['freeform/integrations/<type:[a-zA-Z\-]+>'] = 'freeform/app';
    $rules['freeform/integrations/<type:[a-zA-Z\-]+>/<class:[a-zA-Z0-9]+>'] = 'freeform/app';
    $rules['freeform/integrations/<type:[a-zA-Z\-]+>/<class:[a-zA-Z0-9]+>/new'] = 'freeform/app';
    $rules['freeform/integrations/<type:[a-zA-Z\-]+>/<class:[a-zA-Z0-9]+>/<id:\d+>'] = 'freeform/app';
}

return $rules;
