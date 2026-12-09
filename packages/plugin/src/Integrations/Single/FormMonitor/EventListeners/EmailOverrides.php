<?php

namespace Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners;

use Solspace\Freeform\Events\Jobs\QueueJobEvent;
use Solspace\Freeform\Events\Mailer\BeforeSendEmailEvent;
use Solspace\Freeform\Events\Notifications\PrepareSendNotificationEvent;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Jobs\ProcessAiFieldsJob;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Mailing\CraftMessageAdapter;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;
use Solspace\Freeform\Services\FormsService;

/**
 * Duck-typed message API (`setTo`/`getHeader`/`setHeader`/…).
 * Runtime is {@see CraftMessageAdapter}.
 */
class EmailOverrides extends FeatureBundle
{
    public function __construct(
        private FormMonitorProvider $formMonitorProvider,
        private FormsService $formsService,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(PrepareSendNotificationEvent::class, [$this, 'handleJobPreparation'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(QueueJobEvent::class, [$this, 'handleQueueJob'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeSendEmailEvent::class, [$this, 'handleEmails'])
        ;
    }

    public function handleJobPreparation(PrepareSendNotificationEvent $event): void
    {
        $job = $event->getJob();

        $form = $this->formsService->getFormById($job->formId);
        $isFormMonitorRequest = $this->formMonitorProvider->isRequestFromFormMonitor($form);
        if (!$isFormMonitorRequest) {
            return;
        }

        $formMonitor = $this->formMonitorProvider->getFormMonitor($form);
        if (!$formMonitor) {
            return;
        }

        if (Conditional::class === $job->notificationType) {
            $job->headers = ['X-Form-Monitor' => 'false'];

            return;
        }

        if (!$formMonitor->getTestEmails()) {
            $job->headers = ['X-Form-Monitor' => 'false'];

            return;
        }

        $isProduction = 'production' === strtolower((string) app()->environment());
        if ($formMonitor->getLiveOnly() && !$isProduction) {
            $job->headers = ['X-Form-Monitor' => 'false'];

            return;
        }

        $job->headers = [
            'X-Form-Monitor' => 'true',
            'X-Form-Monitor-Form-Id' => (string) $form->getId(),
            'X-Form-Monitor-Submission-Id' => (string) $job->submissionId,
            'X-Form-Monitor-Request-Id' => (string) $this->formMonitorProvider->getRequestId($form),
            'X-Form-Monitor-Notification-Type' => (string) $job->notificationType,
        ];
    }

    public function handleQueueJob(QueueJobEvent $event): void
    {
        $job = $event->getJob();

        if ($job instanceof ProcessAiFieldsJob) {
            // Keep test submissions in the request so conditional emails retain their suppression header.
            $form = $event->shouldQueue() && $job->formId ? $this->formsService->getFormById($job->formId) : null;
            if ($form && $this->formMonitorProvider->isRequestFromFormMonitor($form)) {
                $event->bypassQueue();
            }

            return;
        }

        if (!$job instanceof SendNotificationsJob) {
            return;
        }

        $headers = $job->headers ?? [];

        if (!$this->formMonitorProvider->isFormMonitorRequestFromHeaders($headers)) {
            return;
        }

        $event->bypassQueue();
    }

    public function handleEmails(BeforeSendEmailEvent $event): void
    {
        $message = $event->getMessage();
        $formMonitorHeader = $message->getHeader('X-Form-Monitor');

        if (null === $formMonitorHeader) {
            return;
        }

        $headerValue = $this->normalizeHeaderValue($formMonitorHeader);

        if ('false' === $headerValue) {
            $event->isValid = false;

            return;
        }

        if ('true' !== $headerValue) {
            return;
        }

        $to = $message->getTo();
        $replyTo = $message->getReplyTo();
        $cc = $message->getCc();
        $bcc = $message->getBcc();

        $message->setTo('inbound@test.formmonitor.com');
        $message->setCc([]);
        $message->setBcc([]);
        $message->setReplyTo([]);

        $this->setHeader($message, 'X-Form-Monitor-To', $to);
        $this->setHeader($message, 'X-Form-Monitor-Reply-To', $replyTo);
        $this->setHeader($message, 'X-Form-Monitor-Cc', $cc);
        $this->setHeader($message, 'X-Form-Monitor-Bcc', $bcc);

        $testTokenHeader = $message->getHeader('X-Form-Monitor-Test-Email-Token');
        if ($testTokenHeader) {
            $testToken = $this->normalizeHeaderValue($testTokenHeader);
            $this->setHeader($message, 'X-Form-Monitor-Test-Email-Token', $testToken);
        }
    }

    private function normalizeHeaderValue($value): string
    {
        if (\is_array($value)) {
            return (string) reset($value);
        }

        return (string) $value;
    }

    /**
     * @param object{setHeader(string, mixed): mixed} $message
     * @param mixed                                   $header
     */
    private function setHeader(object $message, $header, mixed $value): void
    {
        if (!$value) {
            return;
        }

        if (\is_array($value)) {
            $recipients = [];
            foreach ($value as $email => $name) {
                if (empty($email)) {
                    continue;
                }

                $recipient = $email;
                if (!empty($name)) {
                    $recipient = $name.' <'.$email.'>';
                }

                $recipients[] = $recipient;
            }

            $message->setHeader($header, $recipients);
        } else {
            $value = (string) $value;
            $message->setHeader($header, $value);
        }
    }
}
