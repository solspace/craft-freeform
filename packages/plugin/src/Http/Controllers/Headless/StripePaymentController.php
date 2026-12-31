<?php

namespace Solspace\Freeform\Http\Controllers\Headless;

use Illuminate\Http\Request;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutContext;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutService;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\HashHelper;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Headless\HeadlessResponseHelper;
use Solspace\Freeform\Services\Headless\HeadlessSubmitService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * `POST|OPTIONS freeform/api/native/forms/{handle}/payments/stripe/checkpoint` — port of Yii
 * `api\headless\StripePaymentController::actionCheckpoint()`.
 *
 * Validates the final submission (without persisting), verifies the Stripe PaymentIntent belongs to this
 * form/integration/field and stores the payment checkpoint draft.
 */
final class StripePaymentController extends HeadlessController
{
    use ReadsRequestBody;

    public function __construct(
        HeadlessAccessService $access,
        HeadlessResponseHelper $responses,
        FormsService $forms,
        FreeformDispatcher $dispatcher,
        private readonly HeadlessSubmitService $submissions,
        private readonly StripeCheckoutService $checkout,
    ) {
        parent::__construct($access, $responses, $forms, $dispatcher);
    }

    public function __invoke(Request $request, string $handle): Response
    {
        return $this->handle($request, $handle, null, function () use ($request, $handle) {
            $this->access->requireEnabled();

            $site = StripeCheckoutContext::requestedSite($request);
            $form = $site ? $this->forms->getFormByHandle($handle, $site) : $this->requireForm($handle);
            if (!$form) {
                throw new NotFoundHttpException('Form not found.');
            }
            $this->access->requireSubmitAccess($form);

            $checkpoint = self::extractCheckpointPayload($this->body($request));
            if (!$checkpoint) {
                throw new BadRequestHttpException('Missing Stripe payment checkpoint details.');
            }

            $integrationHash = $checkpoint['integration'];
            [$formId, $integrationId, $fieldId] = self::normalizeHashIds(HashHelper::decodeMultiple($integrationHash));
            if ($formId !== $form->getId()) {
                throw new AccessDeniedHttpException('Stripe payment does not belong to this form.');
            }

            $field = $form->getLayout()->getFields()->get($fieldId);
            if (!$field instanceof StripeField || $field->getIntegration()?->getId() !== $integrationId) {
                throw new AccessDeniedHttpException('Stripe payment integration is not valid for this form.');
            }

            $validation = $this->submissions->validateForPayment($form, request());
            if (!$validation['success']) {
                return $this->json($validation, 422, noStore: true);
            }

            $saved = $this->checkout->save($form, $field, $checkpoint['paymentIntentId'], $checkpoint['paymentIntentClientSecret']);
            if (!$saved) {
                return $this->json([
                    'success' => false,
                    'message' => 'The payment details need to be refreshed. Your form values have been kept.',
                    'paymentUpdateRequired' => true,
                ], 409, noStore: true);
            }

            return $this->json(
                $this->responses->success(['paymentIntentId' => $saved->token]),
                noStore: true,
            );
        });
    }

    /**
     * The checkpoint payload must carry the integration hash and the PaymentIntent id as strings.
     *
     * @param array<int|string, mixed> $payload
     *
     * @return null|array{integration: string, paymentIntentId: string, paymentIntentClientSecret: string}
     */
    public static function extractCheckpointPayload(array $payload): ?array
    {
        $integration = $payload['integration'] ?? null;
        $paymentIntentId = $payload['paymentIntentId'] ?? null;

        $paymentIntentClientSecret = $payload['paymentIntentClientSecret'] ?? null;
        if (!\is_string($integration) || !\is_string($paymentIntentId) || !StripeCheckoutContext::isIntentId($paymentIntentId)
            || !\is_string($paymentIntentClientSecret) || '' === $paymentIntentClientSecret) {
            return null;
        }

        return compact('integration', 'paymentIntentId', 'paymentIntentClientSecret');
    }

    /**
     * Decodes the `[formId, integrationId, fieldId]` triple of an integration hash (zeroes for missing parts).
     *
     * @param array<int, mixed> $ids
     *
     * @return array{0: int, 1: int, 2: int}
     */
    public static function normalizeHashIds(array $ids): array
    {
        return [(int) ($ids[0] ?? 0), (int) ($ids[1] ?? 0), (int) ($ids[2] ?? 0)];
    }
}
