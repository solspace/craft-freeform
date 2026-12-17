<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Square\EventListeners;

use CraftCms\Cms\Support\Facades\TemplateHooks;
use Solspace\Freeform\Events\Submissions\RenderSubmissionFieldEvent;
use Solspace\Freeform\Events\Submissions\RenderTableValueEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Fields\SquareField;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Square;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;

use function CraftCms\Cms\renderString;

class RenderTemplates extends FeatureBundle
{
    public function __construct(
        ?FreeformDispatcher $dispatcher = null,
    ) {
        $dispatcher ??= app(FreeformDispatcher::class);
        $dispatcher->listen(RenderSubmissionFieldEvent::class, [$this, 'renderSubmissionFieldTemplate']);
        $dispatcher->listen(RenderTableValueEvent::class, [$this, 'renderTableValue']);

        TemplateHooks::register(
            'freeform.submissions.edit.sidepanel',
            [$this, 'renderSubmissionSidePanel']
        );
    }

    public function renderSubmissionFieldTemplate(RenderSubmissionFieldEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof SquareField) {
            return;
        }

        $template = file_get_contents(__DIR__.'/../Templates/submission-field.twig');

        $squareSvg = file_get_contents(__DIR__.'/../icon.svg');

        $payment = PaymentRecord::findOne([
            'submissionId' => $event->getSubmission()->id,
            'fieldId' => $field->getId(),
        ]);

        if (!$payment) {
            $event->setOutput('<p>No payment found</p>');

            return;
        }

        $event->setOutput(
            renderString(
                $template,
                [
                    'field' => $field,
                    'amount' => $this->priceService->getFormattedAmount($payment->amount, $payment->currency),
                    'currency' => $payment?->currency,
                    'squareSvg' => $squareSvg,
                    'submission' => $event->getSubmission(),
                    'payment' => $payment,
                ]
            )
        );
    }

    public function renderSubmissionSidePanel(array &$context): ?string
    {
        static $rendered = false;

        if ($rendered) {
            return null;
        }

        $submission = $context['submission'];

        $payment = PaymentRecord::findOneOfClass(
            Square::class,
            ['submissionId' => $submission->id],
        );

        if (!$payment) {
            return null;
        }

        $context['payment'] = $payment;
        $context['squareSvg'] = file_get_contents(__DIR__.'/../icon.svg');
        $context['amount'] = $this->priceService->getFormattedAmount($payment->amount, $payment->currency);
        $context['currency'] = $payment->currency;

        $templateContents = file_get_contents(__DIR__.'/../Templates/submission-side-panel.twig');

        $rendered = true;

        return renderString(
            $templateContents,
            $context,
        );
    }

    public function renderTableValue(RenderTableValueEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof SquareField) {
            return;
        }

        $submission = $event->getSubmission();
        $payment = PaymentRecord::findOne([
            'submissionId' => $submission->id,
            'fieldId' => $field->getId(),
        ]);

        if (!$payment) {
            $event->setOutput('-');

            return;
        }

        $event->setOutput(
            $this->priceService->getFormattedAmount($payment->amount, $payment->currency).' '.strtoupper($payment->currency)
        );
    }
}
