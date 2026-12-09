<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/*
 * Submissions CP HTML + export/save/delete have native twins under NativeCpRoutes.
 * index mutations (set-status / undo / undo-history) are also native.
 * Skipped when FREEFORM_NATIVE_CP=1 so Laravel serves the URLs.
 */
if (NativeCpRoutes::isEnabled()) {
    return [];
}

return [
    'freeform/submissions' => 'freeform/submissions/index',
    'freeform/submissions/export' => 'freeform/submissions/export',
    'freeform/submissions/<id:\d+>' => 'freeform/submissions/edit',
    'freeform/submissions/<id:\d+>/uploads/<fieldId:\d+>/<assetId:\d+>' => 'freeform/submissions/download-upload',
    'freeform/submissions/save' => 'freeform/submissions/save',
    'freeform/submissions/delete' => 'freeform/submissions/delete',
    'freeform/submissions/<formHandle:[a-zA-Z0-9\-_]+>' => 'freeform/submissions/index',
];
