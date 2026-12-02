<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Services;

use craft\helpers\App;
use craft\helpers\Assets;
use craft\mail\Message;
use craft\web\View;
use Dompdf\Dompdf;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Mailer\RenderEmailEvent;
use Solspace\Freeform\Events\Mailer\SendEmailEvent;
use Solspace\Freeform\Fields\Implementations\HtmlField;
use Solspace\Freeform\Fields\Implementations\Pro\RichTextField;
use Solspace\Freeform\Fields\Implementations\Pro\SignatureField;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Fields\Interfaces\NoEmailPresenceInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldInterface;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Activity\ActivityDiagnostics;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Helpers\SignatureHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Helpers\TwigHelper;
use Solspace\Freeform\Library\Mailing\MailHandlerInterface;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Library\Templates\NotificationTemplateConfiguration;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\NotificationInterface;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;
use Twig\Error\Error as TwigError;
use Twig\Error\RuntimeError;
use Twig\Markup;
use Twig\Source;

class MailerService extends BaseService implements MailHandlerInterface
{
    public const EVENT_BEFORE_SEND = 'beforeSend';
    public const EVENT_AFTER_SEND = 'afterSend';
    public const EVENT_BEFORE_RENDER = 'beforeRender';

    public const ERROR_CODE_LINES_PROXIMITY = 5;

    public const LOG_CATEGORY = 'freeform_notifications';

    public function __construct(
        $config,
        private RuleValidator $ruleValidator,
    ) {
        parent::__construct($config);
    }

    /**
     * Send out an email to recipients using the given mail template.
     */
    public function sendEmail(
        Form $form,
        RecipientCollection $recipients,
        ?NotificationTemplate $notificationTemplate = null,
        ?Submission $submission = null,
        array $headers = [],
        ?LoggerInterface $logger = null,
        ?NotificationInterface $notification = null,
    ): int {
        $sentMailCount = 0;

        if (null === $notificationTemplate) {
            $this->recordActivity('email-error', $form->getId(), $submission?->id, ['reasonCode' => ActivityContext::MAIL_TEMPLATE_MISSING, 'notificationId' => $notification?->getId()]);
            $logger?->warning('No notification template specified.', ['activityRecorded' => true]);

            return 0;
        }

        $form = $this->resolveNotificationForm($form, $submission);
        $recipients = $this->processRecipients($recipients, $form);
        if (!$recipients) {
            $this->recordActivity('email-error', $form->getId(), $submission?->id, ['reasonCode' => ActivityContext::MAIL_NO_RECIPIENTS, 'notificationId' => $notification?->getId()]);

            return 0;
        }
        $twigVariables = $this->compileTwigVariables($form, $notificationTemplate, $submission);

        $templateMode = \Craft::$app->view->getTemplateMode();
        \Craft::$app->view->setTemplateMode(View::TEMPLATE_MODE_SITE);

        foreach ($recipients as $recipientName => $emailAddress) {
            if (filter_var($recipientName, \FILTER_VALIDATE_EMAIL)) {
                $emailAddress = $recipientName;
            }

            $started = microtime(true);
            $stage = ActivityContext::MAIL_RENDER_FAILED;

            try {
                $logger?->info('Sending email', [
                    'recipient' => $emailAddress,
                    'form' => $form->getName(),
                    'template' => $notificationTemplate->getName(),
                ]);

                $email = $this->compileMessage($notificationTemplate, $twigVariables, $logger, $form);
                $email->setTo([$emailAddress]);

                if ($headers) {
                    $headers = array_map('strval', $headers);
                    $email->setHeaders($headers);
                }

                $sendEmailEvent = new SendEmailEvent(
                    $email,
                    $form,
                    $notificationTemplate,
                    $twigVariables,
                    $submission,
                    $notification,
                );

                $stage = ActivityContext::MAIL_PREPARATION_FAILED;
                $this->trigger(self::EVENT_BEFORE_SEND, $sendEmailEvent);

                if (!$sendEmailEvent->isValid) {
                    $this->recordActivity('email-skipped', $form->getId(), $submission?->id, ['notificationId' => $notification?->getId(), 'reasonCode' => ActivityContext::MAIL_CANCELLED, 'durationMs' => ActivityContext::elapsed($started)]);
                    $logger?->info('Email sending was cancelled by an event listener');

                    continue;
                }

                $stage = ActivityContext::MAIL_SEND_EXCEPTION;
                $emailSent = \Craft::$app->mailer->send($email);

                $this->recordActivity(
                    $emailSent ? 'email-sent' : 'email-error',
                    $form->getId(),
                    $submission?->id,
                    ['notificationId' => $notification?->getId(), 'siteId' => $submission?->siteId, 'reasonCode' => $emailSent ? null : ActivityContext::MAIL_REJECTED, 'durationMs' => ActivityContext::elapsed($started)],
                );

                $stage = ActivityContext::MAIL_AFTER_SEND_FAILED;
                $this->trigger(self::EVENT_AFTER_SEND, $sendEmailEvent);

                if ($emailSent) {
                    ++$sentMailCount;
                } else {
                    $logger?->warning('Email sending failed', ['activityRecorded' => true]);
                }
            } catch (\Exception $exception) {
                $this->recordActivity('email-error', $form->getId(), $submission?->id, ['notificationId' => $notification?->getId(), 'reasonCode' => ActivityContext::exceptionReason($exception, $stage), 'durationMs' => ActivityContext::elapsed($started), 'diagnostics' => ActivityDiagnostics::fromException($exception, ['recipient' => $emailAddress])]);
                $message = $exception->getMessage();
                $context = [
                    'activityRecorded' => true,
                    'template' => $notificationTemplate->getHandle(),
                    'form' => $form->getHandle(),
                ];

                $logger?->error($message, $context);
                $this->notifyAboutEmailSendingError($emailAddress, $notificationTemplate, $exception, $form, $logger);
            }
        }

        \Craft::$app->view->setTemplateMode($templateMode);

        return $sentMailCount;
    }

    /**
     * Renders configurable notification content in the Freeform sandbox.
     *
     * @param string $template  the source template string
     * @param array  $variables any variables that should be available to the template
     *
     * @return string the rendered template
     *
     * @throws TwigError
     */
    public function renderString(string $template, array $variables = []): string
    {
        return FormTemplateTwig::render($template, $variables);
    }

    /** @param bool $trustedTemplate only for bundled templates selected by plugin code */
    public function compileMessage(
        NotificationTemplate $notification,
        array $values,
        ?LoggerInterface $logger = null,
        ?Form $form = null,
        bool $trustedTemplate = false,
    ): Message {
        $sandboxed = !$trustedTemplate;
        $templateValues = $sandboxed ? FormTemplateTwig::prepareContext($values) : $values;
        $render = fn (string $source, string $field, bool $escapeHtml = false): string => $this->renderNotificationString(
            $source,
            $templateValues,
            $field,
            $sandboxed,
            $escapeHtml,
        );

        $fromName = $this->getSystemDefault('fromName', $notification->getFromName(), $templateValues, $sandboxed);
        $fromName = htmlspecialchars_decode($fromName, \ENT_QUOTES);
        $fromEmail = $this->getSystemDefault('fromEmail', $notification->getFromEmail(), $templateValues, $sandboxed);
        // Auto plain-text must come from the final rendered HTML (after extends/wrapper),
        // not from strip_tags() of the Twig source (which still runs `{% extends %}`).
        $text = $notification->isAutoText()
            ? ''
            : $render($notification->getTextBody(), 'Plain-text body');
        $html = $render($notification->getBody(), 'HTML body', true);
        $subject = $render($notification->getSubject(), 'Subject');
        $subject = htmlspecialchars_decode($subject, \ENT_QUOTES);

        if ($notification->getWrapperId()) {
            $wrapper = Freeform::getInstance()->notificationWrappers->getById($notification->getWrapperId());
            if ($wrapper) {
                $html = $this->renderNotificationString(
                    $wrapper->content,
                    array_merge(
                        $templateValues,
                        ['emailBody' => new Markup($html, 'UTF-8')],
                    ),
                    'Wrapper',
                    escapeHtml: true,
                );
            }
        }

        if ($notification->isAutoText() || '' === trim($text)) {
            $logger?->debug('No explicit text body found, generating plain text from rendered HTML');
            $text = $this->htmlToPlainText($html);
        }

        $message = new Message();
        $message->variables = $values;
        $message
            ->setFrom([$fromEmail => $fromName])
            ->setSubject($subject)
        ;

        if ('' === trim($html)) {
            $logger?->debug('No HTML body found, using text body instead');
            $message->setTextBody($text);
        } else {
            $message
                ->setHtmlBody($html)
                ->setTextBody($text)
            ;
        }

        if ($notification->getCc()) {
            $cc = $render($notification->getCc(), 'CC');
            $cc = StringHelper::extractSeparatedValues($cc);
            if (!empty($cc)) {
                // Env resolution stays on saved sender settings only when sandboxed.
                $message->setCc($sandboxed ? $cc : $this->parseEnvInArray($cc));
            }
        }

        if ($notification->getBcc()) {
            $bcc = $render($notification->getBcc(), 'BCC');
            $bcc = StringHelper::extractSeparatedValues($bcc);
            if (!empty($bcc)) {
                $message->setBcc($sandboxed ? $bcc : $this->parseEnvInArray($bcc));
            }
        }

        if ($notification->getReplyToEmail()) {
            $replyToName = $this->resolveSavedSenderValue(
                $notification->getReplyToName() ?? '',
                $render($notification->getReplyToName() ?? '', 'Reply-To Name'),
                'fromName',
                $sandboxed,
            );
            $replyToName = htmlspecialchars_decode($replyToName, \ENT_QUOTES);
            $replyTo = $this->getSystemDefault('replyToEmail', $notification->getReplyToEmail(), $templateValues, $sandboxed);
            if (!empty($replyTo)) {
                if ($replyToName) {
                    $replyTo = [$replyTo => $replyToName];
                }

                $message->setReplyTo($replyTo);
            }
        }

        $presetAssets = $notification->getPresetAssets();

        if ($presetAssets && Freeform::getInstance()->isPro()) {
            if (!\is_array($presetAssets) && TwigHelper::isTwigValue($presetAssets)) {
                $presetAssets = $render($presetAssets, 'Predefined Assets');
                $presetAssets = trim($sandboxed ? $presetAssets : (string) App::parseEnv($presetAssets));

                $delimiters = [',', '.', '|', '!', '?'];

                // Changes '1! 2. 3, 4| 5? 6' --> '1,2,3,4,5,6'
                $presetAssets = str_replace($delimiters, $delimiters[0], $presetAssets);
                $presetAssets = explode($delimiters[0], $presetAssets);
                $presetAssets = array_filter($presetAssets);
            }

            foreach ($presetAssets as $assetId) {
                $asset = \Craft::$app->assets->getAssetById((int) $assetId);
                if ($asset) {
                    $message->attach(
                        $asset->getCopyOfFile(),
                        ['fileName' => $asset->filename]
                    );
                }
            }
        }

        $pdfTemplates = $notification->getPdfTemplateRecords();
        if ($pdfTemplates) {
            foreach ($pdfTemplates as $pdfTemplate) {
                $pdf = $this->renderPdf($pdfTemplate->getBody(), $pdfTemplate->fileName, $values);
                $fileName = $pdf['fileName'];

                $pdfPath = Assets::tempFilePath('pdf');
                file_put_contents($pdfPath, $pdf['content']);

                $message->attach($pdfPath, [
                    'fileName' => $fileName,
                    'contentType' => 'application/pdf',
                ]);

                $logger?->debug('Attached PDF to email', ['fileName' => $fileName]);

                if (file_exists($pdfPath)) {
                    unset($pdfPath);
                }
            }
        }

        if ($notification->isIncludeAttachments() && $form) {
            $fields = $form->getLayout()->getFields();
            foreach ($fields as $field) {
                if ($field instanceof SignatureField) {
                    $this->attachSignature($message, $field, $logger);

                    continue;
                }

                if (!$field instanceof FileUploadInterface || !$field->getHandle()) {
                    continue;
                }

                $fieldValue = $field->getValue();
                $assetIds = $fieldValue ?? [];
                foreach ($assetIds as $assetId) {
                    $asset = \Craft::$app->assets->getAssetById((int) $assetId);
                    if ($asset) {
                        $message->attach(
                            $asset->getCopyOfFile(),
                            ['fileName' => $asset->filename]
                        );

                        $logger?->debug('Attached file to email', ['fileName' => $asset->filename]);
                    }
                }
            }
        }

        $logger?->debug('Message compiled', [
            'from' => $message->getFrom(),
            'cc' => $message->getCc(),
            'bcc' => $message->getBcc(),
            'replyTo' => $message->getReplyTo(),
            'subject' => $message->getSubject(),
            'textBody' => $text,
            'htmlBody' => $html,
            'presetAssets' => $presetAssets,
        ]);

        return $message;
    }

    public function processRecipients(RecipientCollection $recipients, ?Form $form = null): array
    {
        $testToEmailAddress = \Craft::$app->getConfig()->getGeneral()->getTestToEmailAddress();
        if (!empty($testToEmailAddress)) {
            return $testToEmailAddress;
        }

        if (!$form) {
            return $recipients->emailsToArray();
        }

        $variables = [
            'form' => $form,
            'allFields' => iterator_to_array($form->getLayout()->getFields()),
        ];

        foreach ($form->getFields() as $field) {
            $variables[$field->getHandle()] = $field;
        }

        return $recipients->emailsToArray(
            static fn (string $recipient): string => FormTemplateTwig::render($recipient, $variables),
        );
    }

    /**
     * Render previews and notification attachments through the same Twig and PDF pipeline.
     *
     * @return array{fileName: string, content: string}
     */
    public function renderPdf(string $body, string $fileName, array $variables): array
    {
        $fileName = $this->renderNotificationString($fileName, $variables, 'PDF attachment filename');
        $body = $this->renderNotificationString($body, $variables, 'PDF attachment body', escapeHtml: true);

        if (!preg_match('/\.pdf$/i', $fileName)) {
            $fileName .= '.pdf';
        }

        $pdf = new Dompdf();
        $pdf->loadHtml($body);
        $pdf->render();

        return ['fileName' => $fileName, 'content' => $pdf->output()];
    }

    public function compileTwigVariables(Form $form, NotificationTemplate $template, ?Submission $submission = null): array
    {
        $fields = $form->getLayout()->getFields();

        $variables = [];
        $usableFields = [];
        $fieldsAndBlocks = [];

        foreach ($fields as $field) {
            if ($field instanceof HtmlField || $field instanceof RichTextField) {
                $fieldsAndBlocks[] = $field;

                continue;
            }

            if ($field instanceof NoEmailPresenceInterface) {
                continue;
            }

            if ($this->ruleValidator->isFieldHidden($form, $field)) {
                continue;
            }

            $fieldsAndBlocks[] = $field;
            $usableFields[] = $field;
            $variables[$field->getHandle()] = $field;
        }

        // TODO: offload this call to payments plugin with an event
        if ($submission && $form->getLayout()->hasFields(PaymentFieldInterface::class)) {
            $payments = PaymentRecord::findAll(['submissionId' => $submission->getId()]);
            $variables['payments'] = $payments;
        }

        $variables['allFields'] = $usableFields;
        $variables['allFieldsAndBlocks'] = $fieldsAndBlocks;
        $variables['form'] = $form;
        $variables['submission'] = $submission;
        $variables['dateCreated'] = new \DateTime();
        $variables['token'] = $submission?->token;

        $renderEvent = new RenderEmailEvent($form, $template, $variables, $submission);
        $this->trigger(self::EVENT_BEFORE_RENDER, $renderEvent);

        return $renderEvent->getTwigVariables();
    }

    protected function recordActivity(string $event, ?int $formId, ?int $submissionId, array $metadata): void
    {
        try {
            Freeform::getInstance()->get('activity')->record($event, $formId, $submissionId, $metadata);
        } catch (\Throwable) {
            // Optional diagnostics must not change email delivery or its original error handling.
        }
    }

    private function resolveNotificationForm(Form $form, ?Submission $submission = null): Form
    {
        if (!$submission?->siteId) {
            return $form;
        }

        if ((int) $form->getSiteId() === (int) $submission->siteId) {
            return $form;
        }

        $site = \Craft::$app->getSites()->getSiteById($submission->siteId);
        if (!$site) {
            return $form;
        }

        $siteForm = Freeform::getInstance()
            ->forms
            ->getFormById($form->getId(), $site->handle, $form->getUniqueId())
        ;

        if (!$siteForm) {
            return $form;
        }

        $siteForm->valuesFromSubmission($submission);

        return $siteForm;
    }

    private function parseEnvInArray(array $array): array
    {
        return array_map(static fn ($item) => trim(App::parseEnv($item)), $array);
    }

    private function htmlToPlainText(string $html): string
    {
        $withBreaks = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $html) ?? $html;
        $withBreaks = preg_replace(
            '/<\s*\/?\s*(?:p|div|h[1-6]|tr|li|table|section|header|footer|article)(?:\s[^>]*)?>/i',
            "\n",
            $withBreaks,
        ) ?? $withBreaks;
        $text = html_entity_decode(strip_tags($withBreaks), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Resolve Craft env vars only for approved saved sender settings.
     * Twig-rendered submission values stay literal when sandboxed.
     */
    private function resolveSavedSenderValue(string $saved, string $rendered, string $key, bool $sandboxed): string
    {
        if (!$sandboxed) {
            return trim((string) App::parseEnv($rendered));
        }

        $approved = $this->resolveApprovedSenderEnv(trim($saved), $key);
        if (null !== $approved) {
            return $approved;
        }

        return trim($rendered);
    }

    private function resolveApprovedSenderEnv(string $address, string $key): ?string
    {
        $mailSettings = App::mailSettings();
        $currentSiteUid = \Craft::$app->getSites()->getCurrentSite()->uid;
        $overrides = $mailSettings->siteOverrides[$currentSiteUid] ?? null;
        $systemValue = trim((string) ($overrides[$key] ?? $mailSettings->{$key} ?? ''));

        return (new NotificationTemplateConfiguration())->resolveSenderReference($key, $address, $systemValue);
    }

    private function notifyAboutEmailSendingError(
        string $failedRecipient,
        NotificationTemplate $failedNotification,
        \Exception $exception,
        Form $form,
        ?LoggerInterface $logger,
    ): void {
        $freeform = Freeform::getInstance();
        if ($freeform->edition()->isBelow(Freeform::EDITION_LITE)) {
            return;
        }

        // Skip this if the global error notification service is enabled
        if ($freeform->settings->isErrorNotificationEnabled()) {
            return;
        }

        $recipients = $this->getSettingsService()->getFailedNotificationRecipients();
        if (!\count($recipients)) {
            return;
        }

        $recipients = $this->processRecipients($recipients, $form);

        $templateMode = \Craft::$app->view->getTemplateMode();
        \Craft::$app->view->setTemplateMode(View::TEMPLATE_MODE_CP);

        $notificationPath = __DIR__.'/../templates/_templates/email/error-notify.twig';
        $notification = NotificationTemplate::fromFile($notificationPath);

        $code = null;
        if ($exception instanceof RuntimeError) {
            $line = $exception->getTemplateLine();
            $code = $exception->getSourceContext()->getCode();
            $source = explode(\PHP_EOL, $code);
            $proximity = self::ERROR_CODE_LINES_PROXIMITY;

            $code = [
                'lines' => [
                    'first' => max(1, $line - $proximity),
                    'last' => min(\count($source), $line + $proximity),
                    'highlight' => $line,
                ],
                'source' => $source,
            ];
        }

        $message = $this->compileMessage(
            $notification,
            [
                'form' => $form,
                'recipient' => $failedRecipient,
                'exception' => $exception,
                'notification' => $failedNotification,
                'code' => $code,
            ],
            $logger,
            trustedTemplate: true,
        );

        $message->setTo($recipients);

        $logger?->info('Sending email about failed notifications', ['recipients' => $recipients]);

        \Craft::$app->mailer->send($message);
        \Craft::$app->view->setTemplateMode($templateMode);
    }

    private function attachSignature(Message $message, SignatureField $field, ?LoggerInterface $logger): void
    {
        $image = SignatureHelper::decodeImage($field->getValue());
        if (null === $image) {
            return;
        }

        $fileName = 'image/jpeg' === $image['mimeType'] ? 'signature.jpg' : 'signature.png';
        $message->attachContent($image['data'], [
            'fileName' => $fileName,
            'contentType' => $image['mimeType'],
        ]);

        $logger?->debug('Attached signature to email', ['fileName' => $fileName]);
    }

    private function getSystemDefault(string $key, string $address, array $twigVariables, bool $sandboxed): string
    {
        $currentSiteUid = \Craft::$app->getSites()->getCurrentSite()->uid;
        $mailSettings = App::mailSettings();
        $overrides = $mailSettings->siteOverrides[$currentSiteUid] ?? null;
        if ($sandboxed) {
            $generalKey = match ($key) {
                'fromName' => 'systemName',
                'fromEmail' => 'systemEmail',
                'replyToEmail' => 'systemReplyToEmail',
            };
            $isSystemDefault = preg_match(
                '/\A{{\s*(?:general\.'.$generalKey.'|craft\.app\.projectConfig\.get\([\'"]email\.'.$key.'[\'"]\))\s*}}\z/',
                $address,
            );
            if ($isSystemDefault) {
                return trim((string) App::parseEnv($overrides[$key] ?? $mailSettings->{$key}));
            }

            $approved = $this->resolveApprovedSenderEnv(trim($address), $key);
            if (null !== $approved) {
                return $approved;
            }
        } elseif ($overrides) {
            if (!empty($overrides[$key])) {
                if (preg_match('/app\.projectConfig\.get\([\'"]email\.'.$key.'[\'"]\)/', $address)) {
                    $address = $overrides[$key];
                }
            }
        }

        $field = match ($key) {
            'fromName' => 'From Name',
            'fromEmail' => 'From Email',
            'replyToEmail' => 'Reply-To Email',
        };

        $rendered = $this->renderNotificationString($address, $twigVariables, $field, $sandboxed);

        // When sandboxed, do not parseEnv after Twig — submission values must stay literal.
        return $sandboxed ? trim($rendered) : trim((string) App::parseEnv($rendered));
    }

    private function renderNotificationString(string $template, array $variables, string $field, bool $sandboxed = true, bool $escapeHtml = false): string
    {
        try {
            return $sandboxed
                ? FormTemplateTwig::render($template, $variables, $escapeHtml)
                : \Craft::$app->view->getTwig()->createTemplate($template)->render($variables);
        } catch (TwigError $exception) {
            $source = $exception->getSourceContext();
            $name = 'Notification: '.$field;
            // Retain the origin of errors in included templates, but omit generated IDs.
            if ($source && $source->getName() && !str_starts_with($source->getName(), '__string_template__')) {
                $name .= ' ('.$source->getName().')';
            }
            $exception->setSourceContext(new Source($source?->getCode() ?? $template, $name, $source?->getPath() ?? ''));

            throw $exception;
        }
    }
}
