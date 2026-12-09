<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Stripe;

use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers\StripeScriptsController;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for deprecated Yii {@see StripeScriptsController}.
 *
 * Site: `GET freeform/scripts/stripe.js`.
 *
 * @deprecated No longer used in Freeform 5.2.3
 */
final class ScriptsController
{
    public function index(): BinaryFileResponse
    {
        $path = ResourceUrlHelper::alias('@freeform-scripts/front-end/payments/stripe/elements.js');

        if (!is_file($path)) {
            throw new NotFoundHttpException('Resource not found');
        }

        $hash = sha1_file($path) ?: '';
        $timestamp = filemtime($path) ?: time();
        $mtime = gmdate('D, d M Y H:i:s ', $timestamp).'GMT';

        $response = response()->file($path, [
            'Content-Type' => 'text/javascript',
            'Cache-Control' => 'public, max-age=604800, must-revalidate',
            'ETag' => $hash,
            'Last-Modified' => $mtime,
        ]);

        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, 'stripe.js');

        return $response;
    }
}
