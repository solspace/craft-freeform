<?php

use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;

/*
 * Yii fallback for public headless API paths.
 * Native twins live under `freeform/api/native/…` and, when FREEFORM_NATIVE_API is on,
 * are remounted at these same public paths (`packages/plugin/routes/web.php`).
 */
if (NativeApiRoutes::isEnabled()) {
    return [];
}

return [
    'freeform/api/forms/<handle:[\w\-]+>/manifest' => 'freeform/api/headless/manifest/get',
    'freeform/api/forms/<handle:[\w\-]+>/submit' => 'freeform/api/headless/submit/post',
    'freeform/api/forms/<handle:[\w\-]+>/payments/stripe/checkpoint' => 'freeform/api/headless/stripe-payment/checkpoint',
    'freeform/api/forms/<handle:[\w\-]+>/files/<fieldHandle:[\w\-]+>' => 'freeform/api/headless/file-upload/upload',
    'freeform/api/forms/<handle:[\w\-]+>/files/<fieldHandle:[\w\-]+>/delete' => 'freeform/api/headless/file-upload/delete',
    'freeform/api/manifests/<profile:[\w\-]+>/manifest' => 'freeform/api/headless/profile-manifest/get',
    'freeform/api/manifests/<profile:[\w\-]+>/submit' => 'freeform/api/headless/profile-submit/post',
    'freeform/api/headless/spike/multipart' => 'freeform/api/headless/spike/multipart-spike',
];
