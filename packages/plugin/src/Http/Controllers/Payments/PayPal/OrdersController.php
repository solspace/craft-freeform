<?php

namespace Solspace\Freeform\Http\Controllers\Payments\PayPal;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Payments\Concerns\ResolvesPaymentIntegration;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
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
        } catch (\Throwable $e) {
            return $this->asSerializedJson(['errors' => ['Order creation failed: '.$e->getMessage()]], 500);
        }

        return $this->asSerializedJson([
            'id' => $order['id'] ?? null,
            'status' => $order['status'] ?? null,
            'approve' => $order['approve'] ?? null,
        ], 201);
    }

    public function capture(Request $request, string $orderId): Response
    {
        try {
            [$form, $integration, $field] = $this->getRequestItems();
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        } catch (\Throwable $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 500);
        }

        $raw = $this->paymentJson($request);
        $values = \is_array($raw) ? ($raw['values'] ?? null) : null;

        try {
            $result = $this->orderService->captureOrder($form, $integration, $field, $orderId, $values);

            return $this->asSerializedJson($result);
        } catch (\Throwable $e) {
            return $this->asSerializedJson(['errors' => ['Order capture failed: '.$e->getMessage()]], 500);
        }
    }

    protected function getRequestItems(?string $hash = null): array
    {
        return $this->resolvePaymentContext(
            $this->softRequest(),
            'FF-PAYPAL-INTEGRATION',
            $hash,
            handleFormRequest: false,
        );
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

    private function paymentJson(Request $request): ?array
    {
        if (\is_object($this->request) && method_exists($this->request, 'getRawBody')) {
            $decoded = json_decode((string) $this->request->getRawBody(), true);

            return \is_array($decoded) ? $decoded : null;
        }

        $decoded = json_decode($request->getContent() ?: '', true);

        return \is_array($decoded) ? $decoded : null;
    }
}
