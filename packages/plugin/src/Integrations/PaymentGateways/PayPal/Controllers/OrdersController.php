<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\PayPal\Controllers;

use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Services\PayPalCheckoutException;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Services\PayPalOrderService;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Services\PayPalPriceService;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use yii\filters\VerbFilter;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class OrdersController extends BasePayPalController
{
    private const SESSION_TOKENS = 'freeformPayPalCheckoutTokens';

    public $enableCsrfValidation = false;
    protected array|bool|int $allowAnonymous = true;

    public function __construct(
        $id,
        $module,
        $config,
        private IsolatedTwig $isolatedTwig,
        private PayPalOrderService $orderService,
        private PayPalPriceService $priceService,
        private PaymentStorageService $storageService,
    ) {
        parent::__construct($id, $module, $config);
    }

    public function behaviors(): array
    {
        return parent::behaviors() + [
            'paypalOrderMethods' => [
                'class' => VerbFilter::class,
                'actions' => ['create' => ['POST'], 'capture' => ['POST']],
            ],
        ];
    }

    public function actionCreate(): Response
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

        $description = $this->isolatedTwig
            ->render(
                $field->getDescription(),
                [
                    'form' => $field->getForm(),
                    'field' => $field,
                ]
            )
        ;

        $json = json_decode($this->request->getRawBody(), true);
        $this->applyValues($form, $json['values'] ?? null);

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

        // Pages already open during an upgrade can finish newly created orders
        // using the same browser session, even with an older payment script.
        $session = \Craft::$app->getSession();
        $tokens = $session->get(self::SESSION_TOKENS, []);
        $tokens[$order['id']] = $order['checkoutToken'];
        $session->set(self::SESSION_TOKENS, \array_slice($tokens, -12, preserve_keys: true));
        $this->response->getHeaders()->set('Cache-Control', 'no-store');

        return $this->asSerializedJson($order, 201);
    }

    public function actionCapture(string $orderId): Response
    {
        if (!PayPalOrderService::isValidOrderId($orderId)) {
            return $this->asSerializedJson(['errors' => ['Invalid PayPal order ID.']], 400);
        }

        try {
            [$form, $integration, $field] = $this->getRequestItems();
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        } catch (\Throwable $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 500);
        }

        $json = json_decode($this->request->getRawBody(), true);
        $this->applyValues($form, $json['values'] ?? null);
        $token = $json['checkoutToken'] ?? (\Craft::$app->getSession()->get(self::SESSION_TOKENS, [])[$orderId] ?? null);

        try {
            $this->storageService->assertCanStore($form, $integration, 'PayPal');
            $result = $this->orderService->captureOrder($form, $integration, $field, $orderId, \is_string($token) ? $token : null);

            return $this->asSerializedJson($result);
        } catch (PayPalCheckoutException $exception) {
            return $this->asSerializedJson([
                'errors' => [$exception->getMessage()],
                'restart' => $exception->restart,
            ], 409);
        } catch (\InvalidArgumentException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 400);
        } catch (\Throwable) {
            return $this->asSerializedJson(['errors' => ['Unable to confirm your PayPal payment. Retry the confirmation before paying again.']], 503);
        }
    }

    private function applyValues(Form $form, mixed $values): void
    {
        if (!\is_array($values)) {
            return;
        }

        foreach ($form->getLayout()->getFields() as $field) {
            $handle = $field->getHandle();
            if (\array_key_exists($handle, $values)) {
                $field->setValue($values[$handle]);
            }
        }
    }
}
