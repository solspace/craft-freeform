<?php

use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;

/*
 * Yii fallback for public drag-and-drop file upload paths.
 * Native twins remount at these URLs when FREEFORM_NATIVE_API is on (`routes/web.php`).
 */
if (NativeApiRoutes::isEnabled()) {
    return [];
}

return [
    'freeform/files' => 'freeform/file-upload/get',
    'freeform/files/upload' => 'freeform/file-upload/post',
    'freeform/files/delete' => 'freeform/file-upload/delete',
];
