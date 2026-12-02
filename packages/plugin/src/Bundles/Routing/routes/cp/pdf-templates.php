<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/**
 * PDF template pages + mutations have native twins when FREEFORM_NATIVE_CP=1.
 */
$rules = [];

if (!NativeCpRoutes::isEnabled()) {
    $rules['freeform/settings/pdf-templates/save'] = 'freeform/pdf/pdf-templates/save';
    $rules['freeform/settings/pdf-templates/delete'] = 'freeform/pdf/pdf-templates/delete';
    $rules['freeform/settings/pdf-templates/duplicate'] = 'freeform/pdf/pdf-templates/duplicate';
    $rules['freeform/notifications/pdf-templates'] = 'freeform/pdf/pdf-templates/index';
    $rules['freeform/notifications/pdf-templates/new'] = 'freeform/pdf/pdf-templates/create';
    $rules['freeform/notifications/pdf-templates/<id:\d+>'] = 'freeform/pdf/pdf-templates/edit';
    $rules['freeform/settings/pdf-templates'] = 'freeform/pdf/pdf-templates/legacy';
    $rules['freeform/settings/pdf-templates/new'] = 'freeform/pdf/pdf-templates/legacy-create';
    $rules['freeform/settings/pdf-templates/<id:\d+>'] = 'freeform/pdf/pdf-templates/legacy';
}

return $rules;
