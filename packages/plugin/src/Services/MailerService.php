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

use CraftCms\Cms\Asset\AssetsHelper;
use CraftCms\Cms\Cms;
use CraftCms\Cms\Email\Data\EmailSettings;
use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\Assets as AssetsFacade;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\View\TemplateMode;
use Dompdf\Dompdf;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Mailer\AfterSendEmailEvent;
use Solspace\Freeform\Events\Mailer\BeforeSendEmailEvent;
use Solspace\Freeform\Events\Mailer\RenderEmailEvent;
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
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Helpers\SignatureHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Helpers\TwigHelper;
use Solspace\Freeform\Library\Mailing\CraftMessageAdapter;
use Solspace\Freeform\Library\Mailing\MailHandlerInterface;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\NotificationInterface;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;
use Twig\Error\Error as TwigError;
use Twig\Error\LoaderError as TwigLoaderError;
use Twig\Error\SyntaxError as TwigSyntaxError;
use Twig\Markup;
use Twig\Source;

use function CraftCms\Cms\renderString;

/**
 * Send path uses {@see CraftMessageAdapter} → CraftMailable + Mail::send.
 * Duck-types former `craft\mail\Message` APIs for FormMonitor / digest / export / save-form.
 */
class MailerService extends BaseService implements MailHandlerInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see BeforeSendEmailEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_SEND = 'beforeSend';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterSendEmailEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_SEND = 'afterSend';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderEmailEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_RENDER = 'beforeRender';

    public const LOG_CATEGORY = 'freeform_notifications';

    public function __construct(
        private RuleValidator $ruleValidator,
        private IsolatedTwig $isolatedTwig,
        $config = [],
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

        return TemplateMode::with(TemplateMode::Site, function () use (
            $form,
            $recipients,
            $notificationTemplate,
            $submission,
            $headers,
            $logger,
            $notification,
            $twigVariables,
            &$sentMailCount,
        ): int {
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

                    $sendEmailEvent = new BeforeSendEmailEvent(
                        $email,
                        $form,
                        $notificationTemplate,
                        $twigVariables,
                        $submission,
                        $notification,
                    );

                    $stage = ActivityContext::MAIL_PREPARATION_FAILED;
                    $sendEmailEvent = app(FreeformDispatcher::class)->dispatch($sendEmailEvent);

                    if (!$sendEmailEvent->isValid) {
                        $this->recordActivity('email-skipped', $form->getId(), $submission?->id, ['notificationId' => $notification?->getId(), 'reasonCode' => ActivityContext::MAIL_CANCELLED, 'durationMs' => ActivityContext::elapsed($started)]);
                        $logger?->info('Email sending was cancelled by an event listener');

                        continue;
                    }

                    $stage = ActivityContext::MAIL_SEND_EXCEPTION;
                    $emailSent = $email->send();

                    $this->recordActivity(
                        $emailSent ? 'email-sent' : 'email-error',
                        $form->getId(),
                        $submission?->id,
                        ['notificationId' => $notification?->getId(), 'siteId' => $submission?->siteId, 'reasonCode' => $emailSent ? null : ActivityContext::MAIL_REJECTED, 'durationMs' => ActivityContext::elapsed($started)],
                    );

                    $stage = ActivityContext::MAIL_AFTER_SEND_FAILED;
                    app(FreeformDispatcher::class)->dispatch(
                        $sendEmailEvent->toPhase(AfterSendEmailEvent::class)
                    );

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
                }
            }

            return $sentMailCount;
        });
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
            return Env::parse($template) ?? '';
        }

        return renderString($template, $variables);
    }

    public function compileMessage(
        NotificationTemplate $notification,
        array $values,
        ?LoggerInterface $logger = null,
        ?Form $form = null
    ): CraftMessageAdapter {
        $fromName = $this->getSystemDefault('fromName', $notification->getFromName(), $values);
        $fromName = htmlspecialchars_decode($fromName, \ENT_QUOTES);
        $fromEmail = $this->getSystemDefault('fromEmail', $notification->getFromEmail(), $values);
        $text = $this->renderNotificationString($notification->getTextBody(), $values, 'Plain-text body');
        $html = $this->renderNotificationString($notification->getBody(), $values, 'HTML body');
        $subject = $this->renderNotificationString($notification->getSubject(), $values, 'Subject');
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

        $message = new CraftMessageAdapter();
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
            $cc = $this->renderNotificationString($notification->getCc(), $values, 'CC');
            $cc = StringHelper::extractSeparatedValues($cc);
            if (!empty($cc)) {
                $message->setCc($this->parseEnvInArray($cc));
            }
        }

        if ($notification->getBcc()) {
            $bcc = $this->renderNotificationString($notification->getBcc(), $values, 'BCC');
            $bcc = StringHelper::extractSeparatedValues($bcc);
            if (!empty($bcc)) {
                $message->setBcc($this->parseEnvInArray($bcc));
            }
        }

        if ($notification->getReplyToEmail()) {
            $replyToName = trim(Env::parse($this->renderNotificationString($notification->getReplyToName() ?? '', $values, 'Reply-To Name')));
            $replyToName = htmlspecialchars_decode($replyToName, \ENT_QUOTES);
            $replyTo = $this->getSystemDefault('replyToEmail', $notification->getReplyToEmail(), $values);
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
                $presetAssets = trim(Env::parse($this->renderNotificationString($presetAssets, $values, 'Predefined Assets')));

                $delimiters = [',', '.', '|', '!', '?'];

                // Changes '1! 2. 3, 4| 5? 6' --> '1,2,3,4,5,6'
                $presetAssets = str_replace($delimiters, $delimiters[0], $presetAssets);
                $presetAssets = explode($delimiters[0], $presetAssets);
                $presetAssets = array_filter($presetAssets);
            }

            foreach ($presetAssets as $assetId) {
                $asset = AssetsFacade::getAssetById((int) $assetId);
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

                $pdfPath = AssetsHelper::tempFilePath('pdf');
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
                    $asset = AssetsFacade::getAssetById((int) $assetId);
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
        $config = Cms::config();
        $testToEmailAddress = null;
        if (method_exists($config, 'getTestToEmailAddress')) {
            $testToEmailAddress = $config->getTestToEmailAddress();
        } elseif (\property_exists($config, 'testToEmailAddress') && !empty($config->testToEmailAddress)) {
            $testToEmailAddress = (array) $config->testToEmailAddress;
        } else {
            $mailTo = \function_exists('config') ? config('mail.to') : null;
            if (\is_array($mailTo) && !empty($mailTo['address'])) {
                $testToEmailAddress = [(string) $mailTo['address']];
            } elseif (\is_string($mailTo) && '' !== $mailTo) {
                $testToEmailAddress = [$mailTo];
            }
        }
        if (!empty($testToEmailAddress)) {
            return (array) $testToEmailAddress;
        }

        if (!$form) {
            return $recipients->emailsToArray();
        }

        $variables = [
            'form' => $form,
            'allFields' => $form->getLayout()->getFields(),
        ];

        foreach ($form->getFields() as $field) {
            $variables[$field->getHandle()] = $field;
        }

        return $recipients->emailsToArray(
            fn (string $recipient): string => $this->isolatedTwig->render($recipient, $variables),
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

        $renderEvent = app(FreeformDispatcher::class)->dispatch(
            new RenderEmailEvent($form, $template, $variables, $submission)
        );

        $variables = $renderEvent->getTwigVariables();
        // Keep extensions that add to loops during the render event compatible.
        $variables['notification'] = $variables['loops'] ?? [];

        return $variables;
    }

    protected function recordActivity(string $event, ?int $formId, ?int $submissionId, array $metadata): void
    {
        try {
            Freeform::getInstance()->activity->record($event, $formId, $submissionId, $metadata);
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

        $site = Sites::getSiteById($submission->siteId);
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
        return array_map(static fn ($item) => trim(Env::parse($item)), $array);
    }

    private function attachSignature(CraftMessageAdapter $message, SignatureField $field, ?LoggerInterface $logger): void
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

    private function getSystemDefault(string $key, string $address, array $twigVariables): string
    {
        $currentSiteUid = Sites::getCurrentSite()->uid;
        $emailSettings = EmailSettings::fromProjectConfig();
        $overrides = $emailSettings->siteOverrides[$currentSiteUid] ?? null;
        if ($overrides) {
            $overrideValue = match ($key) {
                'fromName' => $overrides->fromName,
                'fromEmail' => $overrides->fromEmail,
                'replyToEmail' => $overrides->replyToEmail,
                default => null,
            };
            if (!empty($overrideValue) && preg_match('/app\.projectConfig\.get\([\'"]email\.'.$key.'[\'"]\)/', $address)) {
                $address = $overrideValue;
            }
        }

        $field = match ($key) {
            'fromName' => 'From Name',
            'fromEmail' => 'From Email',
            'replyToEmail' => 'Reply-To Email',
        };

        return trim(Env::parse($this->renderNotificationString($address, $twigVariables, $field)));
    }

    private function renderNotificationString(string $template, array $variables, string $field): string
    {
        try {
            return $this->renderString($template, $variables);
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
