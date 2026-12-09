<?php

/**
 * Native Craft 6 front-end routes for Freeform (HasRoutes).
 *
 * Middleware: craft, craft.web (no CP auth).
 * Always mounted under NativeApiRoutes::PARALLEL_PREFIX for side-by-side smoke.
 * With FREEFORM_NATIVE_API on (default), headless + tokens + site form + resource proxy paths
 * are also remounted at the real paths Yii used (NativeCpRoutes-style real-prefix pattern).
 */

use CraftCms\Cms\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as LaravelPreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Solspace\Freeform\Http\Controllers\AbTesting\StatisticsTrackerController;
use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;
use Solspace\Freeform\Http\Controllers\Api\TokensController;
use Solspace\Freeform\Http\Controllers\Cp\RepeaterController;
use Solspace\Freeform\Http\Controllers\Embed\EmbedController;
use Solspace\Freeform\Http\Controllers\Files\FileUploadController;
use Solspace\Freeform\Http\Controllers\Headless\FileUploadController as HeadlessFileUploadController;
use Solspace\Freeform\Http\Controllers\Headless\ManifestController as HeadlessManifestController;
use Solspace\Freeform\Http\Controllers\Headless\MultipartSpikeController as HeadlessMultipartSpikeController;
use Solspace\Freeform\Http\Controllers\Headless\ProfileManifestController as HeadlessProfileManifestController;
use Solspace\Freeform\Http\Controllers\Headless\ProfileSubmitController as HeadlessProfileSubmitController;
use Solspace\Freeform\Http\Controllers\Headless\StripePaymentController as HeadlessStripePaymentController;
use Solspace\Freeform\Http\Controllers\Headless\SubmitController as HeadlessSubmitController;
use Solspace\Freeform\Http\Controllers\OAuth\OAuth2AuthCallbackController;
use Solspace\Freeform\Http\Controllers\Payments\Mollie\PaymentController as MolliePaymentController;
use Solspace\Freeform\Http\Controllers\Payments\Mollie\WebhookController as MollieWebhookController;
use Solspace\Freeform\Http\Controllers\Payments\PayPal\OrdersController as PayPalOrdersController;
use Solspace\Freeform\Http\Controllers\Payments\Square\PaymentsController as SquarePaymentsController;
use Solspace\Freeform\Http\Controllers\Payments\Stripe\CallbackController as StripeCallbackController;
use Solspace\Freeform\Http\Controllers\Payments\Stripe\CustomerController as StripeCustomerController;
use Solspace\Freeform\Http\Controllers\Payments\Stripe\PaymentIntentsController as StripePaymentIntentsController;
use Solspace\Freeform\Http\Controllers\Payments\Stripe\ScriptsController as StripeScriptsController;
use Solspace\Freeform\Http\Controllers\Payments\Stripe\WebhookController as StripeWebhookController;
use Solspace\Freeform\Http\Controllers\Queue\QueuePingController;
use Solspace\Freeform\Http\Controllers\Resources\ResourcesController;
use Solspace\Freeform\Http\Controllers\Submit\SubmitController;

$registerTokens = static function (string $path, string $name): void {
    Route::match(['GET', 'OPTIONS'], $path, TokensController::class)
        ->name($name)
    ;
};

$registerHeadless = static function (string $namePrefix): void {
    Route::match(['GET', 'OPTIONS'], 'forms/{handle}/manifest', HeadlessManifestController::class)
        ->where('handle', '[\w\-]+')
        ->name($namePrefix.'headless.manifest')
    ;

    Route::match(['POST', 'OPTIONS'], 'forms/{handle}/submit', HeadlessSubmitController::class)
        ->where('handle', '[\w\-]+')
        ->name($namePrefix.'headless.submit')
    ;

    Route::match(['POST', 'OPTIONS'], 'forms/{handle}/payments/stripe/checkpoint', HeadlessStripePaymentController::class)
        ->where('handle', '[\w\-]+')
        ->name($namePrefix.'headless.stripe.checkpoint')
    ;

    Route::match(['POST', 'OPTIONS'], 'forms/{handle}/files/{fieldHandle}', [HeadlessFileUploadController::class, 'upload'])
        ->where(['handle' => '[\w\-]+', 'fieldHandle' => '[\w\-]+'])
        ->name($namePrefix.'headless.files.upload')
    ;

    Route::match(['POST', 'OPTIONS'], 'forms/{handle}/files/{fieldHandle}/delete', [HeadlessFileUploadController::class, 'delete'])
        ->where(['handle' => '[\w\-]+', 'fieldHandle' => '[\w\-]+'])
        ->name($namePrefix.'headless.files.delete')
    ;

    Route::match(['GET', 'OPTIONS'], 'manifests/{profile}/manifest', HeadlessProfileManifestController::class)
        ->where('profile', '[\w\-]+')
        ->name($namePrefix.'headless.profile.manifest')
    ;

    Route::match(['POST', 'OPTIONS'], 'manifests/{profile}/submit', HeadlessProfileSubmitController::class)
        ->where('profile', '[\w\-]+')
        ->name($namePrefix.'headless.profile.submit')
    ;

    // Dev-only (403 unless devMode). Real path: freeform/api/headless/spike/multipart.
    Route::post('headless/spike/multipart', HeadlessMultipartSpikeController::class)
        ->name($namePrefix.'headless.spike.multipart')
    ;
};

$registerSiteForm = static function (string $namePrefix): void {
    Route::match(['POST', 'OPTIONS'], NativeApiRoutes::REAL_SUBMIT_PATH, SubmitController::class)
        ->name($namePrefix.'submit')
    ;

    // Yii mapped this to submit/validate (no actionValidate); same twin as submit.
    Route::match(['POST', 'OPTIONS'], NativeApiRoutes::REAL_VALIDATE_PATH, SubmitController::class)
        ->name($namePrefix.'validate')
    ;

    Route::match(['POST', 'OPTIONS'], NativeApiRoutes::REAL_QUICK_SAVE_PATH, [SubmitController::class, 'quickSave'])
        ->name($namePrefix.'submit.quick-save')
    ;

    Route::match(['GET', 'POST'], NativeApiRoutes::REAL_QUEUE_PING_PATH, QueuePingController::class)
        ->withoutMiddleware([LaravelPreventRequestForgery::class, PreventRequestForgery::class])
        ->name($namePrefix.'queue.ping')
    ;

    Route::get(NativeApiRoutes::REAL_EMBED_PREFIX.'/{handle}', EmbedController::class)
        ->where('handle', '[\w\-]+')
        ->name($namePrefix.'embed')
    ;

    Route::prefix(NativeApiRoutes::REAL_FILES_PREFIX)->group(static function () use ($namePrefix) {
        Route::post('/', [FileUploadController::class, 'get'])
            ->name($namePrefix.'files.get')
        ;

        Route::post('upload', [FileUploadController::class, 'upload'])
            ->name($namePrefix.'files.upload')
        ;

        Route::post('delete', [FileUploadController::class, 'delete'])
            ->name($namePrefix.'files.delete')
        ;
    });
};

$registerResources = static function (string $namePrefix): void {
    Route::get(NativeApiRoutes::REAL_PLUGIN_JS_PATH, [ResourcesController::class, 'pluginJs'])
        ->name($namePrefix.'resources.plugin-js')
    ;

    Route::get(NativeApiRoutes::REAL_PLUGIN_CSS_PATH, [ResourcesController::class, 'pluginCss'])
        ->name($namePrefix.'resources.plugin-css')
    ;

    Route::get(NativeApiRoutes::REAL_EMBED_JS_PATH, [ResourcesController::class, 'embedJs'])
        ->name($namePrefix.'resources.embed-js')
    ;
};

$registerTokens(NativeApiRoutes::PARALLEL_PREFIX.'/tokens', 'freeform.api.native.tokens');

Route::match(['POST', 'OPTIONS'], NativeApiRoutes::PARALLEL_PREFIX.'/submit', SubmitController::class)
    ->name('freeform.api.native.submit')
;

Route::match(['POST', 'OPTIONS'], NativeApiRoutes::PARALLEL_PREFIX.'/quick-save', [SubmitController::class, 'quickSave'])
    ->name('freeform.api.native.quick-save')
;

Route::prefix(NativeApiRoutes::PARALLEL_PREFIX.'/files')->group(static function () {
    Route::post('/', [FileUploadController::class, 'get'])
        ->name('freeform.api.native.files.get')
    ;

    Route::post('upload', [FileUploadController::class, 'upload'])
        ->name('freeform.api.native.files.upload')
    ;

    Route::post('delete', [FileUploadController::class, 'delete'])
        ->name('freeform.api.native.files.delete')
    ;
});

Route::match(['GET', 'POST'], NativeApiRoutes::PARALLEL_PREFIX.'/queue/ping', QueuePingController::class)
    ->withoutMiddleware([LaravelPreventRequestForgery::class, PreventRequestForgery::class])
    ->name('freeform.api.native.queue.ping')
;

Route::get(NativeApiRoutes::PARALLEL_PREFIX.'/embed/{handle}', EmbedController::class)
    ->where('handle', '[\w\-]+')
    ->name('freeform.api.native.embed')
;

Route::get(NativeApiRoutes::PARALLEL_PREFIX.'/plugin.js', [ResourcesController::class, 'pluginJs'])
    ->name('freeform.api.native.resources.plugin-js')
;

Route::get(NativeApiRoutes::PARALLEL_PREFIX.'/plugin.css', [ResourcesController::class, 'pluginCss'])
    ->name('freeform.api.native.resources.plugin-css')
;

Route::get(NativeApiRoutes::PARALLEL_PREFIX.'/embed.js', [ResourcesController::class, 'embedJs'])
    ->name('freeform.api.native.resources.embed-js')
;

Route::prefix(NativeApiRoutes::PARALLEL_PREFIX)->group(static fn () => $registerHeadless('freeform.api.native.'));

Route::get(NativeApiRoutes::PARALLEL_PREFIX.'/oauth/callback', [OAuth2AuthCallbackController::class, 'callback'])
    ->name('freeform.api.native.oauth.callback')
;

// Soft OAuth2 callback at the real site URL (Yii OAuth2AuthController deleted).
Route::get('freeform/oauth/callback', [OAuth2AuthCallbackController::class, 'callback'])
    ->name('freeform.oauth.callback')
;

Route::get('freeform/repeater/sample-values', [RepeaterController::class, 'sampleValues'])
    ->name('freeform.repeater.sample-values')
;

// Soft AB test tracker (Yii StatisticsTracker deleted).
Route::post('freeform/ab-test/tracker', [StatisticsTrackerController::class, 'track'])
    ->name('freeform.ab-test.tracker')
;

// Soft payment remounts at real site URLs (Yii Integrations/**/Controllers deleted).
Route::post('freeform/payments/stripe/payment-intents', [StripePaymentIntentsController::class, 'create'])
    ->name('freeform.payments.stripe.payment-intents.create')
;
Route::post('freeform/payments/stripe/payment-intents/{paymentIntentId}/amount', [StripePaymentIntentsController::class, 'updateAmount'])
    ->where('paymentIntentId', '[a-zA-Z0-9_]+')
    ->name('freeform.payments.stripe.payment-intents.amount')
;
Route::post('freeform/payments/stripe/payment-intents/{paymentIntentId}/customers', [StripeCustomerController::class, 'customer'])
    ->where('paymentIntentId', '[a-zA-Z0-9_]+')
    ->name('freeform.payments.stripe.customers')
;
Route::get('freeform/payments/stripe/callback', [StripeCallbackController::class, 'callback'])
    ->name('freeform.payments.stripe.callback')
;
Route::match(['POST', 'GET'], 'freeform/payments/stripe/webhook', [StripeWebhookController::class, 'webhooks'])
    ->withoutMiddleware([LaravelPreventRequestForgery::class, PreventRequestForgery::class])
    ->name('freeform.payments.stripe.webhook')
;
Route::get('freeform/scripts/stripe.js', [StripeScriptsController::class, 'index'])
    ->name('freeform.payments.stripe.scripts')
;

Route::post('freeform/payments/paypal/orders', [PayPalOrdersController::class, 'create'])
    ->name('freeform.payments.paypal.orders.create')
;
Route::post('freeform/payments/paypal/orders/{orderId}/capture', [PayPalOrdersController::class, 'capture'])
    ->where('orderId', '[A-Za-z0-9\-_%]+')
    ->name('freeform.payments.paypal.orders.capture')
;

Route::post('freeform/payments/square/payments', [SquarePaymentsController::class, 'create'])
    ->name('freeform.payments.square.payments')
;

Route::post('freeform/payments/mollie/create', [MolliePaymentController::class, 'create'])
    ->name('freeform.payments.mollie.create')
;
Route::get('freeform/payments/mollie/callback', [MolliePaymentController::class, 'callback'])
    ->name('freeform.payments.mollie.callback')
;
Route::post('freeform/payments/mollie/webhook', [MollieWebhookController::class, 'index'])
    ->withoutMiddleware([LaravelPreventRequestForgery::class, PreventRequestForgery::class])
    ->name('freeform.payments.mollie.webhook')
;

if (NativeApiRoutes::isEnabled()) {
    $registerTokens(NativeApiRoutes::REAL_TOKENS_PATH, 'freeform.api.tokens');

    Route::prefix(NativeApiRoutes::REAL_PREFIX)->group(static fn () => $registerHeadless('freeform.api.'));

    $registerSiteForm('freeform.');
    $registerResources('freeform.');
}
