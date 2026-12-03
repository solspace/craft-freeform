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
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use craft\mail\Message;
use craft\web\View;
use Dompdf\Dompdf;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Mailer\RenderEmailEvent;
use Solspace\Freeform\Events\Mailer\SendEmailEvent;
use Solspace\Freeform\Fields\FieldInterface;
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
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\NotificationInterface;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;
use Twig\Error\Error as TwigError;
use Twig\Error\LoaderError as TwigLoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError as TwigSyntaxError;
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
     * Renders a template defined in a string.
     *
     * @param string $template  the source template string
     * @param array  $variables any variables that should be available to the template
     *
     * @return string the rendered template
     *
     * @throws TwigLoaderError
     * @throws TwigSyntaxError
     */
    public function renderString(string $template, array $variables = []): string
    {
        if (preg_match('/^\$(\w+)$/', $template)) {
            return App::parseEnv($template) ?? '';
        }

        return \Craft::$app->view
            ->getTwig()
            ->createTemplate($template)
            ->render($variables)
        ;
    }

    public function compileMessage(
        NotificationTemplate $notification,
        array $values,
        ?LoggerInterface $logger = null,
        ?Form $form = null
    ): Message {
        $sandboxed = null !== $notification->getFormId();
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
        $textValues = $templateValues;
        if (($textValues['loops']['uploadLinks'] ?? null) instanceof Markup && \is_string($textValues['loops']['uploadLinksText'] ?? null)) {
            $textValues['loops']['uploadLinks'] = new Markup($textValues['loops']['uploadLinksText'], 'UTF-8');
        }
        $text = $this->renderNotificationString($notification->getTextBody(), $textValues, 'Plain-text body', $sandboxed);
        $html = $render($notification->getBody(), 'HTML body', true);
        $subject = $render($notification->getSubject(), 'Subject');
        $subject = htmlspecialchars_decode($subject, \ENT_QUOTES);

        if ($notification->getWrapperId()) {
            $wrapper = Freeform::getInstance()->notificationWrappers->getById($notification->getWrapperId());
            if ($wrapper) {
                $html = $this->renderNotificationString(
                    $wrapper->content,
                    array_merge(
                        $values,
                        ['emailBody' => new Markup($html, 'UTF-8')],
                    ),
                    'Wrapper',
                );
            }
        }

        $message = new Message();
        $message->variables = $values;
        $message
            ->setFrom([$fromEmail => $fromName])
            ->setSubject($subject)
        ;

        if (empty($text)) {
            $logger?->debug('No text body found, using HTML body instead');
            $message
                ->setHtmlBody($html)
                ->setTextBody($html)
            ;
        }

        if (empty($html)) {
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
            $replyToName = $render($notification->getReplyToName() ?? '', 'Reply-To Name');
            $replyToName = trim($sandboxed ? $replyToName : App::parseEnv($replyToName));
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
                $presetAssets = trim($sandboxed ? $presetAssets : App::parseEnv($presetAssets));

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
        $body = $this->renderNotificationString($body, $variables, 'PDF attachment body');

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
        $uploads = [];

        foreach ($fields as $field) {
            if ($field instanceof FileUploadInterface && $field->getValue() && !$this->ruleValidator->isFieldHidden($form, $field)) {
                $upload = $this->getNotificationUpload($field, $submission);
                if ($upload['files']) {
                    $uploads[$field->getHandle()] = $upload;
                }
            }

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
        [$uploadLinks, $uploadLinksText] = $this->formatNotificationUploadLinks($uploads);
        $variables['loops'] = [
            'uploads' => $uploads,
            'uploadLinks' => $uploadLinks,
            'uploadLinksText' => $uploadLinksText,
        ];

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

    private function getNotificationUpload(FieldInterface&FileUploadInterface $field, ?Submission $submission): array
    {
        $files = [];
        $assets = \Craft::$app->getAssets();
        foreach ((array) $field->getValue() as $id) {
            $asset = $assets->getAssetById((int) $id);
            if (!$asset) {
                continue;
            }

            $url = $asset->getUrl();
            $url = $url && !UrlHelper::isAbsoluteUrl($url) ? UrlHelper::absoluteUrl($url) : $url;
            if ($url && !preg_match('~^https?://~i', $url)) {
                $url = null;
            }
            $downloadUrl = $url;
            if (null === $downloadUrl && $submission?->id && $field->getId()) {
                $site = $field->getForm()->getSiteHandle();
                $downloadUrl = UrlHelper::cpUrl(
                    'freeform/submissions/'.$submission->id.'/uploads/'.$field->getId().'/'.$asset->id,
                    $site ? ['site' => $site] : null,
                );
                if (!UrlHelper::isAbsoluteUrl($downloadUrl)) {
                    $downloadUrl = UrlHelper::absoluteUrl($downloadUrl);
                }
            }

            $files[] = ['filename' => $asset->getFilename(), 'url' => $url, 'downloadUrl' => $downloadUrl];
        }

        return ['handle' => $field->getHandle(), 'label' => $field->getLabel(), 'files' => $files];
    }

    private function formatNotificationUploadLinks(array $uploads): array
    {
        $html = [];
        $text = [];
        foreach ($uploads as $upload) {
            $items = [];
            $lines = [];
            foreach ($upload['files'] as $file) {
                $filename = $file['filename'];
                $url = $file['downloadUrl'];
                $items[] = $url ? Html::a(Html::encode($filename), $url) : Html::encode($filename);
                $lines[] = $url ? $filename.': '.$url : $filename;
            }
            $html[] = '<strong>'.Html::encode($upload['label']).'</strong><br>'.implode('<br>', $items);
            $text[] = $upload['label']."\n".implode("\n", $lines);
        }

        return [new Markup(implode('<br><br>', $html), 'UTF-8'), implode("\n\n", $text)];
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

            if (str_starts_with($address, '$') && 'replyToEmail' !== $key) {
                $settings = Freeform::getInstance()->settings->getSettingsModel();
                $configuredDefault = 'fromEmail' === $key ? $settings->defaultFromEmail : $settings->defaultFromName;
                if ($address === $configuredDefault) {
                    return trim((string) App::parseEnv($configuredDefault));
                }
            }
        }
        if ($overrides) {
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

        $address = $this->renderNotificationString($address, $twigVariables, $field, $sandboxed);

        return trim($sandboxed ? $address : App::parseEnv($address));
    }

    private function renderNotificationString(string $template, array $variables, string $field, bool $sandboxed = false, bool $escapeHtml = false): string
    {
        try {
            return $sandboxed
                ? FormTemplateTwig::render($template, $variables, $escapeHtml)
                : $this->renderString($template, $variables);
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
