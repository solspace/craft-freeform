<?php

use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;

/*
 * Element option JSON APIs. Native twins under `freeform/api/native/elements/…`.
 * `elements/entries/statuses` has no Yii action implementation — skip (generic `elements/statuses` covers it).
 */
if (NativeApiRoutes::isEnabled()) {
    return [];
}

return [
    // Generic
    'freeform/api/elements/statuses' => 'freeform/api/elements/generic-element/statuses',

    // Assets
    'freeform/api/elements/assets/fields' => 'freeform/api/elements/asset/field-options',

    // Entries
    'freeform/api/elements/entries/entry-types' => 'freeform/api/elements/entry/get-entry-types',
    'freeform/api/elements/entries/fields' => 'freeform/api/elements/entry/get-field-options',
    'freeform/api/elements/entries/statuses' => 'freeform/api/elements/entry/statuses',

    // Users
    'freeform/api/elements/users/fields' => 'freeform/api/elements/user/field-options',

    // Categories
    'freeform/api/elements/categories/fields' => 'freeform/api/elements/category/get-fields',

    // Tags
    'freeform/api/elements/tags/fields' => 'freeform/api/elements/tag/get-fields',
];
