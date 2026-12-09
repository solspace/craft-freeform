<?php

use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;

// Element mapping JSON. Native twins: EntryElementsController / UserElementsController.
if (NativeApiRoutes::isEnabled()) {
    return [];
}

return [
    'freeform/api/elements/entries/attributes' => 'freeform/api/elements/entry/attributes',
    'freeform/api/elements/entries/custom-fields' => 'freeform/api/elements/entry/custom-fields',
    'freeform/api/elements/users/attributes/mapping' => 'freeform/api/elements/user/attribute-mapping',
    'freeform/api/elements/users/fields/mapping' => 'freeform/api/elements/user/field-mapping',
];
