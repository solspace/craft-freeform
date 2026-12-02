<?php

use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;
use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;
use Solspace\Freeform\Library\Cp\SettingsPageContext;

/**
 * Settings / demo-templates / setup.
 * Native twins cover settings pages + mutations + codepack when FREEFORM_NATIVE_CP=1.
 */
$rules = [];

if (!NativeCpRoutes::isEnabled()) {
    $rules['freeform/settings/add-demo-template'] = 'freeform/settings/add-demo-template';
    $rules['freeform/settings/add-email-template'] = 'freeform/settings/add-email-template';
    $rules['freeform/settings/add-success-template'] = 'freeform/settings/add-success-template';
    $rules['freeform/settings/demo-templates'] = 'freeform/codepack/list-contents';
    $rules['freeform/settings/setup'] = 'freeform/app';
    $rules['freeform/settings'] = 'freeform/settings/index';
    $rules['freeform/settings/form-monitor'] = 'freeform/settings/form-monitor';
    foreach (SettingsPageContext::SECTIONS as $section) {
        $rules['freeform/settings/'.$section] = 'freeform/settings/provide-setting';
    }
    $rules['freeform/settings/limited-users'] = 'freeform/app';
    $rules['freeform/settings/limited-users/<id:\d+>'] = 'freeform/app';
    $rules['freeform/settings/limited-users/new'] = 'freeform/app';
}

if (!NativeApiRoutes::isEnabled()) {
    $rules['freeform/api/setup/options'] = 'freeform/setup/options';
    $rules['freeform/api/setup/save'] = 'freeform/setup/save';
}

return $rules;
