<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\PayPal\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Fields\PayPalField;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\PayPal;
use Solspace\Freeform\Library\Helpers\HashHelper;

class PayPalOrderService
{
    private const CHECKOUT_TOKEN_LIFETIME = 86400;

    private PayPalPaymentService $payments;

    public function __construct(
        private IntegrationClientProvider $clientProvider,
        private IntegrationLoggerProvider $loggerProvider,
        private PayPalPriceService $priceService = new PayPalPriceService(),
    ) {
        $this->payments = new PayPalPaymentService($clientProvider, $priceService);
    }

    public static function isValidOrderId(string $orderId): bool
    {
        return 1 === preg_match('/^[A-Z0-9]{1,50}$/D', $orderId);
    }

    public function createOrder(Form $form, PayPal $integration, PayPalField $field, string $description, string $hash, int $amount, string $currency): array
    {
        $client = $this->clientProvider->getAuthorizedClient($integration);

        $endpoint = $integration->getApiRootUrl().'/v2/checkout/orders';

        $payload = [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'amount' => [
                    'currency_code' => $currency,
                    'value' => number_format($amount / 100, 2, '.', ''),
                ],
                'description' => $description,
                'custom_id' => $hash,
            ]],
            'application_context' => [
                'user_action' => 'PAY_NOW',
            ],
        ];

        $response = $client->post($endpoint, [RequestOptions::JSON => $payload]);
        $order = json_decode((string) $response->getBody(), false, 512, \JSON_THROW_ON_ERROR);
        $orderId = $order->id ?? '';
        if (!\is_string($orderId) || !self::isValidOrderId($orderId)) {
            throw new \RuntimeException('PayPal did not create a valid order.');
        }

        $approve = null;
        foreach ($order->links ?? [] as $link) {
            if ('approve' === ($link->rel ?? '')) {
                $approve = $link->href ?? null;

                break;
            }
        }

        $scope = $this->checkoutScope($form, $integration, $field, $orderId, $amount, strtoupper($currency));
        $token = Crypt::encryptString(json_encode([
            'scope' => $scope,
            'expires' => time() + self::CHECKOUT_TOKEN_LIFETIME,
        ], \JSON_THROW_ON_ERROR));

        return ['id' => $orderId, 'status' => (string) $order->status, 'approve' => $approve, 'checkoutToken' => $token];
    }

    public function captureOrder(Form $form, PayPal $integration, PayPalField $field, string $orderId, ?string $checkoutToken = null): array
    {
        if (!self::isValidOrderId($orderId)) {
            throw new \InvalidArgumentException('Invalid PayPal order ID.');
        }

        $amount = $this->priceService->getAmount($form, $field);
        $currency = strtoupper($field->getCurrency());
        $hash = HashHelper::hash([$form->getId(), $integration->getId(), $field->getId()]);
        $scope = $this->checkoutScope($form, $integration, $field, $orderId, $amount, $currency);
        $lock = Cache::lock('freeform-paypal-'.hash('sha256', $integration->getApiRootUrl().'|'.$integration->getClientId().'|'.$orderId), 120);
        if (!$lock->get()) {
            throw new PayPalCheckoutException('PayPal is still processing this payment. Retry the confirmation shortly.');
        }

        try {
            $client = $this->clientProvider->getAuthorizedClient($integration);
            $order = $this->payments->getOrder($client, $integration, $orderId);
            $unit = $this->payments->getPurchaseUnit($order, $orderId, $hash);

            if ('COMPLETED' === ($order->status ?? null) || !empty($unit->payments->captures)) {
                return $this->confirmCapture($order, $unit, $orderId, $amount, $currency);
            }

            if (!\in_array($order->status ?? null, ['CREATED', 'SAVED', 'APPROVED', 'PAYER_ACTION_REQUIRED', 'VOIDED'], true)) {
                throw new PayPalCheckoutException('PayPal has not confirmed this payment. Retry the confirmation shortly.');
            }
            if (
                'VOIDED' === $order->status
                || !$this->payments->matchesAmount($unit->amount ?? null, $amount, $currency)
                || !$this->matchesCheckout($checkoutToken, $scope)
            ) {
                throw new PayPalCheckoutException('Restart PayPal checkout to continue. Your form values are still here.', restart: true);
            }
            if ('APPROVED' !== $order->status) {
                throw new PayPalCheckoutException('PayPal has not confirmed your approval yet. Retry the confirmation shortly.');
            }

            $order = $this->captureApprovedOrder($client, $integration, $orderId);
            $unit = $this->payments->getPurchaseUnit($order, $orderId, $hash);

            return $this->confirmCapture($order, $unit, $orderId, $amount, $currency);
        } finally {
            $lock->release();
        }
    }

    private function captureApprovedOrder(Client $client, PayPal $integration, string $orderId): object
    {
        $url = $integration->getApiRootUrl().'/v2/checkout/orders/'.$orderId.'/capture';
        $fundingDeclined = false;

        try {
            $response = $client->post($url, [
                RequestOptions::HEADERS => [
                    'PayPal-Request-Id' => substr(hash('sha256', 'freeform-paypal-capture|'.$orderId), 0, 38),
                    'Prefer' => 'return=representation',
                ],
                RequestOptions::JSON => new \stdClass(),
            ]);
            $order = json_decode((string) $response->getBody(), false, 512, \JSON_THROW_ON_ERROR);
            if (\is_object($order) && isset($order->purchase_units)) {
                return $order;
            }
        } catch (GuzzleException|\JsonException $exception) {
            if ($exception instanceof RequestException && 422 === $exception->getResponse()?->getStatusCode()) {
                $error = json_decode((string) $exception->getResponse()->getBody());
                $fundingDeclined = 'INSTRUMENT_DECLINED' === ($error->details[0]->issue ?? null);
            }
            $this->loggerProvider->getLogger($integration)->warning('Checking PayPal order status after an incomplete capture response.', ['orderId' => $orderId]);
        }

        // The response can be lost after PayPal has already collected the payment.
        $order = $this->payments->getOrder($client, $integration, $orderId);
        if ($fundingDeclined && 'APPROVED' === ($order->status ?? null) && empty($order->purchase_units[0]->payments->captures)) {
            throw new PayPalCheckoutException('PayPal declined the payment method. Restart checkout to choose another one.', restart: true);
        }

        return $order;
    }

    private function confirmCapture(object $order, object $unit, string $orderId, int $amount, string $currency): array
    {
        try {
            $this->payments->getCompletedCapture($order, $unit, $amount, $currency);
        } catch (\InvalidArgumentException) {
            throw new PayPalCheckoutException('PayPal has not confirmed a matching payment. Retry the confirmation before paying again.');
        }

        return ['status' => 'COMPLETED', 'id' => $orderId];
    }

    private function checkoutScope(Form $form, PayPal $integration, PayPalField $field, string $orderId, int $amount, string $currency): array
    {
        return ['freeform-paypal-capture', $form->getId(), $integration->getId(), $field->getId(), $integration->getApiRootUrl(), $integration->getClientId(), $orderId, $amount, $currency];
    }

    private function matchesCheckout(?string $token, array $scope): bool
    {
        if (!$token || \strlen($token) > 2048) {
            return false;
        }

        try {
            $checkout = json_decode(Crypt::decryptString($token), true, 8, \JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return false;
        }

        return $scope === ($checkout['scope'] ?? null) && ($checkout['expires'] ?? 0) >= time();
    }
}
