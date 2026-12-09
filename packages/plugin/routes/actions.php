<?php

/**
 * Native Craft 6 action routes for Freeform (HasRoutes).
 *
 * Mounted automatically by Craft under `actions/freeform/...` (site) and
 * `{cpTrigger}/actions/freeform/...` (CP), so `action="freeform/submit"`
 * hidden inputs and `actions/freeform/...` requests resolve natively.
 */

use Illuminate\Support\Facades\Route;
use Solspace\Freeform\Http\Controllers\Files\FileUploadController;
use Solspace\Freeform\Http\Controllers\Submit\SubmitController;

Route::match(['POST', 'OPTIONS'], 'submit', SubmitController::class);
Route::match(['POST', 'OPTIONS'], 'submit/validate', SubmitController::class);
Route::match(['POST', 'OPTIONS'], 'submit/quick-save', [SubmitController::class, 'quickSave']);

Route::prefix('files')->group(static function () {
    Route::post('/', [FileUploadController::class, 'get']);
    Route::post('upload', [FileUploadController::class, 'upload']);
    Route::post('delete', [FileUploadController::class, 'delete']);
});
