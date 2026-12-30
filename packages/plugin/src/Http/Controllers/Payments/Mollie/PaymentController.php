<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Mollie;

use CraftCms\Cms\Support\Facades\Entries;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Payments\Concerns\ResolvesPaymentIntegration;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Controllers\MolliePaymentController;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Fields\MollieField;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Mollie;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MolliePaymentService;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MolliePriceService;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Helpers\ComparisonHelper;
use Solspace\Freeform\Library\Helpers\HashHelper;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see MolliePaymentController}.
 *
 * Site: `POST freeform/payments/mollie/create`, `GET freeform/payments/mollie/callback`.
 */
class PaymentController
{
    use ResolvesPaymentIntegration;
    use RespondsWithSerializedJson;

    public const PAYMENT_STATUS_PARAM = 'freeformPaymentStatus';

    /** @deprecated test/compat surface for legacy Yii `$controller->request` stubs */
    public mixed $request = null;

    public function __construct(
        private readonly IntegrationClientProvider $clientProvider,
        private readonly IsolatedTwig $isolatedTwig,
        private readonly PaymentStorageService $storageService,
    ) {}

    public function actionIndex($id = null): Response
    {
        return $this->create($this->softRequest());
    }

    public function actionCallback(): RedirectResponse
    {
        return $this->callback($this->softRequest());
    }

    public function create(Request $request): Response
    {
        try {
            [$form, $integration, $field] = $this->getRequestItems();
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        $this->applyPostedFieldValues($form, $request);
        $this->applyLegacyPostedValues($form);

        try {
            $this->storageService->assertCanStore($form, $integration, 'Mollie');
        } catch (\InvalidArgumentException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 400);
        }

        $priceService = new MolliePriceService();

        try {
            $amount = $priceService->getAmount($form, $field) / 100;
        } catch (\Throwable $e) {
            return $this->asSerializedJson(['errors' => ['Invalid amount: '.$e->getMessage()]], 400);
        }

        $body = $this->paymentBody($request);
        $currency = strtoupper($field->getCurrency());
        $description = $this->resolveDescription($field, $form);
        $returnOrigin = $this->resolveReturnOrigin($form, $body, $request);
        $redirectUrl = $this->buildCallbackUrl($form, $integration, $field, $returnOrigin);
        $webhookUrl = (string) ($body['webhookUrl'] ?? $integration->getWebhookUrl() ?? '');

        if ($amount <= 0) {
            return $this->asSerializedJson(['errors' => ['Missing amount']], 400);
        }

        try {
            $this->clientProvider->getAuthorizedClient($integration);
            $paymentService = new MolliePaymentService($integration);

            $payment = $paymentService->createPayment([
                'amount' => [
                    'currency' => $currency,
                    'value' => number_format($amount, 2, '.', ''),
                ],
                'description' => $description,
                'redirectUrl' => $redirectUrl,
                'webhookUrl' => $webhookUrl,
                'metadata' => [
                    'formId' => $form->getId(),
                    'fieldHandle' => $field->getHandle(),
                ],
            ]);

            return $this->asSerializedJson([
                'success' => true,
                'payment' => $payment,
                'checkoutUrl' => $payment['_links']['checkout']['href'] ?? null,
                'paymentId' => $payment['id'] ?? null,
            ]);
        } catch (IntegrationException $e) {
            return $this->asSerializedJson(['errors' => ['Payment creation failed: '.$e->getMessage()]], 500);
        } catch (\Exception $e) {
            return $this->asSerializedJson(['errors' => ['Internal server error: '.$e->getMessage()]], 500);
        }
    }

    public function callback(Request $request): RedirectResponse
    {
        [$form, $integration, $field] = $this->getRequestItems();

        $sessionKey = Mollie::SESSION_RETURN_KEY.$form->getId();
        $context = session()->pull($sessionKey);

        $paymentId = \is_array($context) ? ($context['paymentId'] ?? null) : null;
        $sourceUrl = \is_array($context) ? ($context['sourceUrl'] ?? null) : null;

        $fallbackUrl = $sourceUrl ?: Url::siteUrl();

        $status = $this->fetchPaymentStatus($integration, $paymentId);

        if (!\in_array($status, ['paid', 'authorized'], true)) {
            return redirect()->away($this->appendStatus($fallbackUrl, $status ?: 'failed'));
        }

        session()->flash(Form::SUBMISSION_FLASH_KEY, $form->getId());

        return redirect()->away($this->resolveSuccessDestination($field, $form, $fallbackUrl));
    }

    /**
     * @return array{0: Form, 1: Mollie, 2: MollieField}
     */
    protected function getRequestItems(?string $hash = null): array
    {
        $request = $this->softRequest();
        $hash ??= $request->query('integration') ?? $request->input('integration');
        if (!$hash || !\is_string($hash)) {
            throw new NotFoundHttpException('Integration not found');
        }

        $ids = HashHelper::decodeMultiple($hash);
        $formId = $ids[0] ?? 0;
        $fieldId = $ids[2] ?? 0;

        $form = Freeform::getInstance()->forms->getFormById($formId);
        if (!$form) {
            throw new NotFoundHttpException('Form not found');
        }

        $form->disableFunctionality(['captchas']);
        $form->handleRequest($request, true);
        $this->applyPostedFieldValues($form, $request);
        $this->applyPostedFieldValues($form, $request);
        $this->applyLegacyPostedValues($form);

        $field = $form->getLayout()->getFields()->get($fieldId);
        if (!$field instanceof MollieField) {
            throw new NotFoundHttpException('Mollie field not found');
        }

        $integration = $field->getIntegration();
        if (!$integration instanceof Mollie) {
            throw new NotFoundHttpException('Mollie integration not found');
        }

        return [$form, $integration, $field];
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

    private function applyLegacyPostedValues(Form $form): void
    {
        if (!\is_object($this->request) || !method_exists($this->request, 'getRawBody')) {
            return;
        }

        $json = json_decode((string) $this->request->getRawBody() ?: '[]', true) ?: [];
        $values = $json['values'] ?? [];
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

    private function resolveDescription(MollieField $field, Form $form): string
    {
        $description = $field->getDescription();

        try {
            return $this->isolatedTwig->render($description, [
                'form' => $form,
                'field' => $field,
            ]);
        } catch (\Throwable) {
            return $description;
        }
    }

    private function resolveSuccessDestination(MollieField $field, Form $form, string $fallbackUrl): string
    {
        $fieldRedirect = trim((string) $field->getRedirectUrl());
        if ('' !== $fieldRedirect) {
            return $this->renderTwig($fieldRedirect, $form) ?: $this->appendStatus($fallbackUrl, 'paid');
        }

        $behavior = $form->getSettings()->getBehavior();

        return match ($behavior->successBehavior) {
            BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL => Freeform::getInstance()->forms->renderReturnUrlTwig(
                $form,
                renderAdvanced: $this->isolatedTwig->render(...),
            ) ?: $this->appendStatus($fallbackUrl, 'paid'),
            BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_ENTRY => $this->resolveEntryUrl($behavior) ?: $this->appendStatus($fallbackUrl, 'paid'),
            default => $this->appendStatus($fallbackUrl, 'paid'),
        };
    }

    private function resolveEntryUrl(BehaviorSettings $behavior): ?string
    {
        $entryIds = $behavior->entryId ?? [];
        $entryId = \is_array($entryIds) ? reset($entryIds) : $entryIds;
        if (!$entryId) {
            return null;
        }

        return Entries::getEntryById((int) $entryId)?->getUrl();
    }

    private function buildCallbackUrl(
        Form $form,
        Mollie $integration,
        MollieField $field,
        ?string $returnOrigin = null,
    ): string {
        $hash = HashHelper::hash([$form->getId(), $integration->getId(), $field->getId()]);
        $params = ['integration' => $hash];

        if ($returnOrigin) {
            return rtrim($returnOrigin, '/').'/freeform/payments/mollie/callback?'.http_build_query($params);
        }

        return Url::siteUrl('freeform/payments/mollie/callback', $params);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function resolveReturnOrigin(Form $form, array $body, Request $request): ?string
    {
        $candidate = $body['returnOrigin'] ?? $request->header('Origin');
        if (!\is_string($candidate) || '' === trim($candidate)) {
            return null;
        }

        $origin = $this->normalizeOrigin($candidate);
        if (!$origin) {
            return null;
        }

        $allowed = app(HeadlessAccessService::class)->getEffectiveOrigins($form);
        foreach ($allowed as $pattern) {
            if (!\is_string($pattern) || '' === $pattern || '*' === $pattern) {
                continue;
            }

            $pattern = rtrim($pattern, '/');
            if (str_contains($pattern, '*')) {
                if (ComparisonHelper::stringMatchesWildcard($pattern, $origin)) {
                    return $origin;
                }

                continue;
            }

            if ($pattern === $origin) {
                return $origin;
            }
        }

        return null;
    }

    private function normalizeOrigin(string $value): ?string
    {
        $parts = parse_url(trim($value));
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (!\in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $origin = $scheme.'://'.$parts['host'];
        if (isset($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        return $origin;
    }

    private function fetchPaymentStatus(Mollie $integration, ?string $paymentId): ?string
    {
        if (!$paymentId) {
            return null;
        }

        try {
            $this->clientProvider->getAuthorizedClient($integration);
            $payment = (new MolliePaymentService($integration))->getPayment($paymentId);

            return $payment['status'] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function renderTwig(string $template, Form $form): string
    {
        if ('' === trim($template)) {
            return '';
        }

        try {
            return $this->isolatedTwig->render($template, [
                'form' => $form,
                'submission' => $form->getSubmission(),
            ]);
        } catch (\Throwable) {
            return $template;
        }
    }

    private function appendStatus(string $url, string $status): string
    {
        if (!Url::isAbsoluteUrl($url)) {
            $url = Url::siteUrl($url);
        }

        return Url::urlWithParams($url, [self::PAYMENT_STATUS_PARAM => $status]);
    }
}
