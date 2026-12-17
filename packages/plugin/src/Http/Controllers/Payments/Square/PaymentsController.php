<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Square;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Payments\Concerns\ResolvesPaymentIntegration;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Fields\SquareField;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Services\SquarePaymentService;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Services\SquarePriceService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Integrations\PaymentGateways\Square\Controllers\PaymentsController}.
 *
 * Site: `POST freeform/payments/square/payments`.
 */
class PaymentsController
{
    use ResolvesPaymentIntegration;
    use RespondsWithSerializedJson;

    /** @deprecated test/compat surface for legacy Yii `$controller->request` stubs */
    public mixed $request = null;

    public function __construct(
        private readonly IntegrationClientProvider $clientProvider,
        private readonly PaymentStorageService $storageService,
    ) {}

    public function actionCreate(): Response
    {
        return $this->create($this->softRequest());
    }

    public function create(Request $request): Response
    {
        try {
            [$form, $integration, $field] = $this->getRequestItems();
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        $this->applyPostedFieldValues($form, $request);

        try {
            $this->storageService->assertCanStore($form, $integration, 'Square');
        } catch (\InvalidArgumentException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 400);
        }

        $priceService = new SquarePriceService();

        try {
            $amount = $priceService->getAmount($form, $field);
        } catch (\Throwable $e) {
            return $this->asSerializedJson(['errors' => ['Invalid amount: '.$e->getMessage()]], 400);
        }

        $body = $this->paymentBody($request);
        $currency = strtoupper($field->getCurrency());
        $nonce = (string) ($body['nonce'] ?? '');

        if (!$amount || !$nonce) {
            return $this->asSerializedJson(['errors' => ['Missing amount or nonce']], 400);
        }

        $payload = [
            'idempotency_key' => bin2hex(random_bytes(16)),
            'amount_money' => [
                'amount' => $amount,
                'currency' => $currency,
            ],
            'source_id' => $nonce,
            'location_id' => $integration->getLocationId(),
            'reference_id' => SquarePaymentService::getReference($form, $field),
        ];

        try {
            $client = $this->clientProvider->getAuthorizedClient($integration);
            $response = $client->post('/v2/payments', [
                RequestOptions::JSON => $payload,
            ]);

            $data = json_decode($response->getBody()->getContents(), true);

            $payment = $data['payment'] ?? [];
            $status = (string) ($payment['status'] ?? '');

            $isSuccessful = 'COMPLETED' === $status;

            return $this->asSerializedJson([
                'success' => $isSuccessful,
                'payment' => $payment,
                'submissionId' => $form->getSubmission()->id ?? null,
            ], $response->getStatusCode());
        } catch (\Throwable $e) {
            $statusCode = 500;
            $errors = ['Square payment failed'];

            if ($e instanceof RequestException && $e->hasResponse()) {
                $statusCode = $e->getResponse()->getStatusCode() ?: 500;

                try {
                    $json = json_decode((string) $e->getResponse()->getBody(), true);
                    if (isset($json['errors']) && \is_array($json['errors'])) {
                        $errors = [];
                        foreach ($json['errors'] as $err) {
                            $detail = $err['detail'] ?? ($err['message'] ?? 'Payment error');
                            $code = $err['code'] ?? null;
                            $errors[] = $code ? \sprintf('%s (%s)', $detail, $code) : $detail;
                        }
                    }
                } catch (\Throwable) {
                }
            }

            return $this->asSerializedJson([
                'success' => false,
                'errors' => $errors,
            ], $statusCode);
        }
    }

    protected function getRequestItems(?string $hash = null): array
    {
        return $this->resolvePaymentContext(
            $this->softRequest(),
            'FF-SQUARE-INTEGRATION',
            $hash,
            fieldGuard: static fn ($f) => $f instanceof SquareField,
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

    /**
     * @return array<string, mixed>
     */
    private function paymentBody(Request $request): array
    {
        if (\is_object($this->request) && method_exists($this->request, 'getRawBody')) {
            return json_decode((string) $this->request->getRawBody() ?: '[]', true) ?: [];
        }

        return json_decode($request->getContent() ?: '[]', true) ?: [];
    }
}
