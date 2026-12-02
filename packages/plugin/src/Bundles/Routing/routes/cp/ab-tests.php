<?php

use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;
use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/**
 * A/B test CP shells + JSON API.
 * Native twins: AppShellPageController (FREEFORM_NATIVE_CP) and AbTestsController (FREEFORM_NATIVE_API).
 *
 * plain rule arrays (Yii UrlManager hydrates UrlRule) — was `new yii\web\UrlRule`.
 */
$rules = [];

if (!NativeCpRoutes::isEnabled()) {
    $rules['freeform/ab-tests'] = 'freeform/app';
    $rules['freeform/ab-tests/<id:\d+>'] = 'freeform/app';
}

if (!NativeApiRoutes::isEnabled()) {
    $rules[] = [
        'pattern' => 'freeform/api/ab-tests/<id:\d+>',
        'route' => 'freeform/ab-tests/get-one',
        'verb' => ['GET'],
    ];
    $rules[] = [
        'pattern' => 'freeform/api/ab-tests',
        'route' => 'freeform/ab-tests/list',
        'verb' => ['GET'],
    ];
    $rules[] = [
        'pattern' => 'freeform/api/ab-tests',
        'route' => 'freeform/ab-tests/post',
        'verb' => ['POST'],
    ];
    $rules[] = [
        'pattern' => 'freeform/api/ab-tests/<id:\d+>',
        'route' => 'freeform/ab-tests/post',
        'verb' => ['POST'],
    ];
    $rules[] = [
        'pattern' => 'freeform/api/ab-tests/<id:\d+>/delete',
        'route' => 'freeform/ab-tests/delete',
        'verb' => ['POST'],
    ];
    $rules[] = [
        'pattern' => 'freeform/api/ab-tests/statistics',
        'route' => 'freeform/ab-tests/statistics',
        'verb' => ['GET'],
    ];
    $rules[] = [
        'pattern' => 'freeform/api/ab-tests/dashboard',
        'route' => 'freeform/ab-tests/dashboard',
        'verb' => ['GET'],
    ];
}

return $rules;
