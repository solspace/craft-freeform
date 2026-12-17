<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Mollie\EventListeners;

use Solspace\Freeform\Events\Submissions\RenderSubmissionFieldEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Fields\MollieField;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MollieSubmissionPayments;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;

use function CraftCms\Cms\renderString;

class RenderTemplates extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderSubmissionFieldEvent::class, [$this, 'renderSubmissionFieldTemplate'])
        ;
    }

    public function renderSubmissionFieldTemplate(RenderSubmissionFieldEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof MollieField) {
            return;
        }

        $template = file_get_contents(__DIR__.'/../Templates/submission-field.twig');

        $payment = PaymentRecord::findOne([
            'submissionId' => $event->getSubmission()->id,
            'fieldId' => $field->getId(),
        ]);

        if (!$payment) {
            $event->setOutput('<div class="field"><div class="heading"><label><span>'.$field->getLabel().'</span></label></div><div class="mollie"><p>No payment found</p></div></div>');

            return;
        }

        $metadata = json_decode($payment->metadata ?? '{}', true);
        $amount = $payment->amount ? (float) $payment->amount : 0;
        $currency = $payment->currency ?? 'EUR';
        $status = $payment->status ?? 'unknown';

        $event->setOutput(
            renderString($template, [
                'field' => $field,
                'submission' => $event->getSubmission(),
                'payment' => $payment,
                'amount' => $amount,
                'currency' => $currency,
                'status' => $status,
                'method' => $metadata['method'] ?? null,
                'deliveryHoldReason' => app(MollieSubmissionPayments::class)->getDeliveryHoldReason($event->getSubmission()),
            ])
        );
    }
}
