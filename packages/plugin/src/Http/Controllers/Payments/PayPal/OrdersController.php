<?php

namespace Solspace\Freeform\Http\Controllers\Payments\PayPal;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Payments\Concerns\ResolvesPaymentIntegration;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Fields\PayPalField;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\PayPal;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Services\PayPalCheckoutException;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Services\PayPalOrderService;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Services\PayPalPriceService;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Integrations\PaymentGateways\PayPal\Controllers\OrdersController}.
 *
 * Site: `POST freeform/payments/paypal/orders` (+ capture).
 */
class OrdersController
{
    use ResolvesPaymentIntegration;
    use RespondsWithSerializedJson;

    private const SESSION_TOKENS = 'freeform.paypal.checkoutTokens';

    /** @deprecated test/compat surface for legacy Yii `$controller->request` stubs */
    public mixed $request = null;

    public function __construct(
        private readonly IsolatedTwig $isolatedTwig,
        private readonly PayPalOrderService $orderService,
        private readonly PayPalPriceService $priceService,
        private readonly PaymentStorageService $storageService,
    ) {}

    public function actionCreate(): Response
    {
        return $this->create($this->softRequest());
    }

    public function actionCapture(string $orderId): Response
    {
        return $this->capture($this->softRequest(), $orderId);
    }

    public function create(Request $request): Response
    {
        try {
            [$form, $integration, $field, $hash] = $this->getRequestItems();

            if (!$integration->getClientId() || !$integration->getClientSecret()) {
                throw new \Exception('PayPal integration credentials are not configured');
            }
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        } catch (\Exception $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 400);
        }

        $description = $this->isolatedTwig->render(
            $field->getDescription(),
            ['form' => $field->getForm(), 'field' => $field],
        );

        $this->applyPostedFieldValues($form, $request);
        $this->applyLegacyPostedValues($form);

        try {
            $this->storageService->assertCanStore($form, $integration, 'PayPal');
            $amount = $this->priceService->getAmount($form, $field);
        } catch (\InvalidArgumentException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 400);
        }

        $currency = $field->getCurrency();

        try {
            $order = $this->orderService->createOrder($form, $integration, $field, $description, $hash, $amount, $currency);
        } catch (\Throwable) {
            return $this->asSerializedJson(['errors' => ['Unable to create a PayPal order. Please try again.']], 503);
        }

        if ($request->hasSession()) {
            $tokens = $request->session()->get(self::SESSION_TOKENS, []);
            $tokens[$order['id']] = $order['checkoutToken'];
            $request->session()->put(self::SESSION_TOKENS, \array_slice($tokens, -12, preserve_keys: true));
        }

        $response = $this->asSerializedJson($order, 201);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public function capture(Request $request, string $orderId): Response
    {
        if (!PayPalOrderService::isValidOrderId($orderId)) {
            return $this->asSerializedJson(['errors' => ['Invalid PayPal order ID.']], 400);
        }

        try {
            [$form, $integration, $field] = $this->getRequestItems();
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        $this->applyPostedFieldValues($form, $request);
        $this->applyLegacyPostedValues($form);
        $token = $request->input('checkoutToken');
        if (null === $token && $request->hasSession()) {
            $token = $request->session()->get(self::SESSION_TOKENS, [])[$orderId] ?? null;
        }

        try {
            $this->storageService->assertCanStore($form, $integration, 'PayPal');
            $result = $this->orderService->captureOrder($form, $integration, $field, $orderId, \is_string($token) ? $token : null);

            return $this->asSerializedJson($result);
        } catch (PayPalCheckoutException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()], 'restart' => $exception->restart], 409);
        } catch (\InvalidArgumentException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 400);
        } catch (\Throwable) {
            return $this->asSerializedJson(['errors' => ['Unable to confirm your PayPal payment. Retry the confirmation before paying again.']], 503);
        }
    }

    protected function getRequestItems(?string $hash = null): array
    {
        $context = $this->resolvePaymentContext(
            $this->softRequest(),
            'FF-PAYPAL-INTEGRATION',
            $hash,
            handleFormRequest: false,
            fieldGuard: static fn ($field): bool => $field instanceof PayPalField,
        );
        if (!$context[1] instanceof PayPal || $context[2]->getIntegration()?->getId() !== $context[1]->getId()) {
            throw new NotFoundHttpException('PayPal integration not found');
        }

        return $context;
    }

    protected function asSerializedJson(mixed $content, ?int $status = null, ?array $context = null): Response
    {
        return $this->serializedJson($content, $status, $context);
    }

    private function softRequest(): Request
    {
        if ($this->request instanceof Request) {
            return $this->request;
        }

        return request();
    }

    private function applyLegacyPostedValues($form): void
    {
        if (!\is_object($this->request) || !method_exists($this->request, 'getRawBody')) {
            return;
        }

        $json = json_decode((string) $this->request->getRawBody(), true);
        $values = $json['values'] ?? null;
        if (!\is_array($values)) {
            return;
        }

        foreach ($form->getLayout()->getFields() as $formField) {
            $handle = $formField->getHandle();
            if (\array_key_exists($handle, $values)) {
                $formField->setValue($values[$handle]);
            }
        }
    }
}
