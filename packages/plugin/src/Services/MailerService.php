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
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\View\TemplateMode;
use Dompdf\Dompdf;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Mailer\AfterSendEmailEvent;
use Solspace\Freeform\Events\Mailer\BeforeSendEmailEvent;
use Solspace\Freeform\Events\Mailer\RenderEmailEvent;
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
use Solspace\Freeform\Library\Activity\ActivityPolicy;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Helpers\SignatureHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Helpers\TwigHelper;
use Solspace\Freeform\Library\Mailing\CraftMessageAdapter;
use Solspace\Freeform\Library\Mailing\MailHandlerInterface;
use Solspace\Freeform\Library\Mailing\RetryableNotificationPreparationException;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\NotificationInterface;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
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
        return $this->sendNotification($form, $recipients, $notificationTemplate, $submission, $headers, $logger, $notification);
    }

    public function sendEmailForJob(
        Form $form,
        RecipientCollection $recipients,
        NotificationTemplate $notificationTemplate,
        Submission $submission,
        array $headers,
        LoggerInterface $logger,
        ?NotificationInterface $notification,
    ): int {
        return $this->sendNotification($form, $recipients, $notificationTemplate, $submission, $headers, $logger, $notification, allowPreparationRetry: true);
    }

    public function reportNotificationFailure(
        int $stage,
        ?int $formId,
        ?int $submissionId,
        ?int $notificationId,
        ?int $siteId,
        ?LoggerInterface $logger = null,
        ?\Throwable $exception = null,
        ?float $started = null,
        ?Form $form = null,
    ): void {
        $reason = $exception ? ActivityContext::exceptionReason($exception, $stage) : $stage;
        $metadata = ActivityPolicy::metadata([
            'reasonCode' => $reason,
            'mailStage' => $stage,
            'notificationId' => $notificationId,
            'siteId' => $siteId,
            'durationMs' => null === $started ? null : ActivityContext::elapsed($started),
            'diagnostics' => $exception instanceof TransportExceptionInterface ? ActivityDiagnostics::fromException($exception) : null,
        ] + ActivityContext::mailTemplateLocation($exception));

        $this->recordActivity('email-error', $formId, $submissionId, $metadata);

        $title = ActivityContext::REASONS[$reason][0];

        try {
            $logger ??= Freeform::getInstance()->logger->getLogger(self::LOG_CATEGORY);
            $logger->error($title, ['activityRecorded' => true, 'formId' => $formId, 'submissionId' => $submissionId] + $metadata);
        } catch (\Throwable) {
            // A logging failure must not interrupt email processing.
        }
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
        $sandboxed = $notification->usesRestrictedTwig();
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
            $textValues['notification']['uploadLinks'] = $textValues['loops']['uploadLinks'];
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
                    sandboxed: !(bool) $wrapper->allowAdvancedTwig,
                    escapeHtml: true,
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
            $cc = $render($notification->getCc(), 'CC');
            $cc = StringHelper::extractSeparatedValues($cc);
            if (!empty($cc)) {
                $message->setCc($sandboxed || NotificationTemplateTwig::isBasic($notification->getCc()) ? $cc : $this->parseEnvInArray($cc));
            }
        }

        if ($notification->getBcc()) {
            $bcc = $render($notification->getBcc(), 'BCC');
            $bcc = StringHelper::extractSeparatedValues($bcc);
            if (!empty($bcc)) {
                $message->setBcc($sandboxed || NotificationTemplateTwig::isBasic($notification->getBcc()) ? $bcc : $this->parseEnvInArray($bcc));
            }
        }

        if ($notification->getReplyToEmail()) {
            $replyToName = $render($notification->getReplyToName() ?? '', 'Reply-To Name');
            $replyToName = trim($sandboxed || NotificationTemplateTwig::isBasic($notification->getReplyToName()) ? $replyToName : (string) Env::parse($replyToName));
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
                $basicAssets = $sandboxed || NotificationTemplateTwig::isBasic($presetAssets);
                $presetAssets = $render($presetAssets, 'Predefined Assets');
                $presetAssets = trim($basicAssets ? $presetAssets : (string) Env::parse($presetAssets));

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
                $pdf = $this->renderSavedPdf($pdfTemplate, $values);
                $fileName = $pdf['fileName'];

                $pdfPath = AssetsHelper::tempFilePath('pdf');
                file_put_contents($pdfPath, $pdf['content']);

                $message->attach($pdfPath, [
                    'fileName' => $fileName,
                    'contentType' => 'application/pdf',
                ]);

                $logger?->debug('Attached PDF to email');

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

                        $logger?->debug('Attached file to email');
                    }
                }
            }
        }

        $logger?->debug('Message compiled');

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
            'allFields' => iterator_to_array($form->getLayout()->getFields()),
        ];

        foreach ($form->getFields() as $field) {
            $variables[$field->getHandle()] = $field;
        }

        return $recipients->emailsToArray(
            static fn (string $recipient): string => FormTwigScope::ManualRecipients->render($form, $recipient, $variables),
        );
    }

    /**
     * Render a PDF using restricted Twig unless the caller has approved full Twig.
     *
     * @return array{fileName: string, content: string}
     */
    public function renderPdf(string $body, string $fileName, array $variables, bool $sandboxed = true): array
    {
        $fileName = $this->renderNotificationString($fileName, $variables, 'PDF attachment filename', $sandboxed);
        $body = $this->renderNotificationString($body, $variables, 'PDF attachment body', $sandboxed, escapeHtml: true);

        if (!preg_match('/\.pdf$/i', $fileName)) {
            $fileName .= '.pdf';
        }

        $pdf = new Dompdf();
        $pdf->loadHtml($body);
        $pdf->render();

        return ['fileName' => $fileName, 'content' => $pdf->output()];
    }

    /** @return array{fileName: string, content: string} */
    public function renderSavedPdf(PdfTemplateRecord $template, array $variables): array
    {
        return $this->renderPdf($template->getBody(), $template->fileName, $variables, sandboxed: !$template->isAdvancedTwigApproved());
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

    private function sendNotification(
        Form $form,
        RecipientCollection $recipients,
        ?NotificationTemplate $notificationTemplate,
        ?Submission $submission,
        array $headers,
        ?LoggerInterface $logger,
        ?NotificationInterface $notification,
        bool $allowPreparationRetry = false,
    ): int {
        $started = microtime(true);
        $notificationId = $notification?->getId();
        $siteId = $submission?->siteId ?: $form->getSiteId();

        if (null === $notificationTemplate) {
            $this->reportNotificationFailure(ActivityContext::MAIL_TEMPLATE_MISSING, $form->getId(), $submission?->id, $notificationId, $siteId, $logger, form: $form);

            return 0;
        }

        $stage = ActivityContext::MAIL_FORM_RESOLUTION_FAILED;

        try {
            $form = $this->resolveNotificationForm($form, $submission);
            $stage = ActivityContext::MAIL_RECIPIENT_RESOLUTION_FAILED;
            $addresses = $this->processRecipients($recipients, $form);
            if (!$addresses) {
                $this->reportNotificationFailure(ActivityContext::MAIL_NO_RECIPIENTS, $form->getId(), $submission?->id, $notificationId, $siteId, $logger, form: $form);

                return 0;
            }

            $stage = ActivityContext::MAIL_VARIABLES_FAILED;
            $twigVariables = $this->compileTwigVariables($form, $notificationTemplate, $submission);
        } catch (\Throwable $exception) {
            $this->reportNotificationFailure($stage, $form->getId(), $submission?->id, $notificationId, $siteId, $logger, $exception, $started, $form);

            $retryable = $exception instanceof QueryException
                ? !$exception instanceof UniqueConstraintViolationException && !str_starts_with((string) $exception->getCode(), '23')
                : $exception instanceof \RuntimeException;
            if ($allowPreparationRetry && $retryable) {
                // Use catalog text to keep the scheduler's error record free of submission data.
                throw new RetryableNotificationPreparationException(ActivityContext::REASONS[$stage][0], $stage);
            }

            return 0;
        }

        return TemplateMode::with(TemplateMode::Site, function () use ($form, $submission, $notificationTemplate, $notification, $headers, $logger, $addresses, $twigVariables, $notificationId, $siteId): int {
            $sentMailCount = 0;
            foreach ($addresses as $recipientName => $emailAddress) {
                if (filter_var($recipientName, \FILTER_VALIDATE_EMAIL)) {
                    $emailAddress = $recipientName;
                }

                $started = microtime(true);
                $stage = ActivityContext::MAIL_RENDER_FAILED;
                $metadata = ['notificationId' => $notificationId, 'siteId' => $siteId];

                try {
                    $logger?->info('Preparing email notification');
                    $email = $this->compileMessage($notificationTemplate, $twigVariables, $logger, $form);

                    $stage = ActivityContext::MAIL_PREPARATION_FAILED;
                    $email->setTo([$emailAddress]);
                    if ($headers) {
                        $email->setHeaders(array_map('strval', $headers));
                    }

                    $sendEmailEvent = app(FreeformDispatcher::class)->dispatch(
                        new BeforeSendEmailEvent($email, $form, $notificationTemplate, $twigVariables, $submission, $notification),
                    );

                    if (!$sendEmailEvent->isValid) {
                        $this->recordActivity('email-skipped', $form->getId(), $submission?->id, $metadata + [
                            'reasonCode' => ActivityContext::MAIL_CANCELLED,
                            'durationMs' => ActivityContext::elapsed($started),
                        ]);

                        continue;
                    }

                    $stage = ActivityContext::MAIL_SEND_EXCEPTION;
                    if ($email->send()) {
                        ++$sentMailCount;
                        $this->recordActivity('email-sent', $form->getId(), $submission?->id, $metadata + ['durationMs' => ActivityContext::elapsed($started)]);
                    } else {
                        $this->reportNotificationFailure(ActivityContext::MAIL_REJECTED, $form->getId(), $submission?->id, $notificationId, $siteId, $logger, exception: $email->getSendFailure(), started: $started, form: $form);
                    }

                    $stage = ActivityContext::MAIL_AFTER_SEND_FAILED;
                    app(FreeformDispatcher::class)->dispatch($sendEmailEvent->toPhase(AfterSendEmailEvent::class));
                } catch (\Throwable $exception) {
                    $this->reportNotificationFailure($stage, $form->getId(), $submission?->id, $notificationId, $siteId, $logger, $exception, $started, $form);
                }
            }

            return $sentMailCount;
        });
    }

    private function getNotificationUpload(FieldInterface&FileUploadInterface $field, ?Submission $submission): array
    {
        $files = [];
        foreach ((array) $field->getValue() as $id) {
            $asset = AssetsFacade::getAssetById((int) $id);
            if (!$asset) {
                continue;
            }

            $url = $asset->getUrl();
            $url = $url && !Url::isAbsoluteUrl($url) ? Url::absoluteUrl($url) : $url;
            if ($url && !preg_match('~^https?://~i', $url)) {
                $url = null;
            }
            $downloadUrl = $url;
            if (null === $downloadUrl && $submission?->id && $field->getId()) {
                $site = $field->getForm()->getSiteHandle();
                $downloadUrl = Url::cpUrl(
                    'freeform/submissions/'.$submission->id.'/uploads/'.$field->getId().'/'.$asset->id,
                    $site ? ['site' => $site] : null,
                );
                if (!Url::isAbsoluteUrl($downloadUrl)) {
                    $downloadUrl = Url::absoluteUrl($downloadUrl);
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

        $logger?->debug('Attached signature to email');
    }

    private function getSystemDefault(string $key, string $address, array $twigVariables, bool $sandboxed): string
    {
        if (NotificationTemplateTwig::isBasic($address)) {
            $sandboxed = true;
            $address = NotificationTemplateTwig::editorSource($address);
        }
        $currentSiteUid = Sites::getCurrentSite()->uid;
        $emailSettings = EmailSettings::fromProjectConfig();
        $overrides = $emailSettings->siteOverrides[$currentSiteUid] ?? null;
        if ($sandboxed) {
            if (NotificationTemplateTwig::isSenderDefault($key, $address)) {
                return trim((string) $emailSettings->resolveForSite(Sites::getCurrentSite()->id)->{$key});
            }

            if (str_starts_with($address, '$') && 'replyToEmail' !== $key) {
                $settings = Freeform::getInstance()->settings->getSettingsModel();
                $configuredDefault = 'fromEmail' === $key ? $settings->defaultFromEmail : $settings->defaultFromName;
                if ($address === $configuredDefault) {
                    return trim((string) Env::parse($configuredDefault));
                }
            }
        }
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

        $address = $this->renderNotificationString($address, $twigVariables, $field, $sandboxed);

        return trim($sandboxed ? $address : (string) Env::parse($address));
    }

    private function renderNotificationString(string $template, array $variables, string $field, bool $sandboxed = false, bool $escapeHtml = false): string
    {
        try {
            return $sandboxed || NotificationTemplateTwig::isBasic($template)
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
