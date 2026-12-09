<?php

namespace Solspace\Freeform\Http\Controllers\Api\Templates;

use CraftCms\Cms\Support\Facades\Sites;
use Faker\Factory;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Form\Submissions\FakeDataProvider;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationLoggerProvider;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsPostedContentProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\Api\ErrorCollection;
use Solspace\Freeform\Library\Helpers\FileHelper;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\Notifications\BuilderNotificationAccess;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mime\Part\DataPart;

use function CraftCms\Cms\craftAuth;

/**
 * Native Craft 6 CP endpoints — notification template preview, test send and delete.
 *
 *  `POST freeform/api/native/templates/preview` — compile the posted (unsaved) template against fake submission
 *    data and return the rendered message (`to,cc,bcc,from,subject,htmlBody,textBody,replyTo,attachments`);
 *    a compile failure is a 400 `{errors: {template: {preview: [.]}}}` exactly as Yii.
 *  `POST freeform/api/native/templates/send-test` — same compile, then actually send to `targetEmail`
 *    (201 empty, or 400 `{errors: ["Failed to send test email"]}`).
 *  `POST freeform/api/native/templates/notifications/delete` — delete a form-specific template
 *    (`NOTIFICATIONS_MANAGE`; 204, 400 without an id, 404 for a missing / non-form-specific template).
 *
 * Legacy Yii: `api/templates/NotificationsController::{actionPreviewTemplate,actionSendTest,actionDelete}`.
 *
 * Preview and test send both require permission to manage the form and its notification template.
 */
final class NotificationTemplateToolsController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly MailerService $mailer,
        private readonly FakeDataProvider $fakeDataProvider,
        private readonly NotificationLoggerProvider $loggerProvider,
        private readonly NotificationsPostedContentProvider $postedContentProvider,
    ) {}

    public function preview(Request $request): Response
    {
        $post = $this->body($request);
        $formId = self::parseFormId($post);
        $form = $this->requireBuilderAccess($post, $formId);

        try {
            $email = $this->withPostedSiteContext($post, function () use ($post, $form, $request) {
                [$form, $template, $logger] = $this->extractVariables($post, $form, $request);

                $variables = $this->mailer->compileTwigVariables($form, $template, $form->getSubmission());
                $message = $this->mailer->compileMessage($template, $variables, $logger, $form);

                return $message->getSymfonyEmail();
            });
        } catch (NotFoundHttpException $exception) {
            throw $exception;
        } catch (\Exception $exception) {
            $errors = new ErrorCollection();
            $errors->add('template', 'preview', ['Failed to compile template: '.$exception->getMessage()]);

            return $this->apiErrorResponse(new ApiException(400, $errors));
        }

        return $this->serializedJson([
            'to' => Factory::create()->email(),
            'cc' => $email->getCc(),
            'bcc' => $email->getBcc(),
            'from' => $email->getFrom(),
            'subject' => $email->getSubject(),
            'htmlBody' => $email->getHtmlBody(),
            'textBody' => $email->getTextBody(),
            'replyTo' => $email->getReplyTo(),
            'attachments' => array_map(
                static fn (DataPart $attachment) => self::attachmentSummary(
                    $attachment->getFilename(),
                    $attachment->getMediaType(),
                    \strlen((string) $attachment->getBody()),
                ),
                $email->getAttachments(),
            ),
        ]);
    }

    public function sendTest(Request $request): Response
    {
        $post = $this->body($request);
        $formId = self::parseFormId($post);
        $form = $this->requireBuilderAccess($post, $formId);

        $recipient = self::parseTargetEmail($post['targetEmail'] ?? null);
        if (null === $recipient) {
            throw new BadRequestHttpException('A target email is required');
        }

        $isSent = $this->withPostedSiteContext($post, function () use ($post, $form, $recipient, $request): int {
            [$form, $template, $logger] = $this->extractVariables($post, $form, $request);

            return $this->mailer->sendEmail(
                $form,
                RecipientCollection::fromArray([$recipient]),
                $template,
                $form->getSubmission(),
                [],
                logger: $logger,
            );
        });

        if (!$isSent) {
            return $this->serializedJson(['errors' => ['Failed to send test email']], 400);
        }

        return $this->emptyJson(201);
    }

    public function destroy(Request $request): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE);

        $id = self::parseTemplateId($this->body($request)['id'] ?? null);
        if (null === $id) {
            return $this->serializedJson(['errors' => ['No ID provided']], 400);
        }

        $template = NotificationTemplateRecord::find()
            ->where(['id' => $id])
            ->andWhere(['not', ['formId' => null]])
            ->one()
        ;

        if (!$template) {
            return $this->serializedJson(['errors' => ['Template not found']], 404);
        }

        $template->delete();

        return $this->emptyJson(204);
    }

    private function requireBuilderAccess(array $post, int $formId): Form
    {
        $templateId = $post['id'] ?? null;
        $form = app(BuilderNotificationAccess::class)->requireForm($formId, $post['site'] ?? null, null === $templateId);

        if (null !== $templateId && !NotificationTemplateRecord::findOne([
            'id' => BuilderNotificationAccess::requireId($templateId),
            'formId' => $formId,
        ])) {
            throw new NotFoundHttpException('Form template not found.');
        }

        return $form;
    }

    /**
     * @param array<int|string, mixed> $body
     *
     * @throws BadRequestHttpException
     */
    public static function parseFormId(array $body): int
    {
        $formId = filter_var($body['formId'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$formId) {
            throw new BadRequestHttpException('A form ID is required');
        }

        return $formId;
    }

    /**
     * Non-empty, trimmed string — anything else means "no recipient".
     */
    public static function parseTargetEmail(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }

        $value = trim($value);

        return '' === $value ? null : $value;
    }

    /**
     * Template ids are record ids (integers) — non-numeric ids are treated as "no id".
     */
    public static function parseTemplateId(mixed $value): ?int
    {
        $id = filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return false === $id ? null : $id;
    }

    /**
     * Site handle posted by the builder (`site`), if any.
     *
     * @param array<int|string, mixed> $body
     */
    public static function parseSiteHandle(array $body): ?string
    {
        $site = $body['site'] ?? null;

        return \is_string($site) && '' !== $site ? $site : null;
    }

    /**
     * Yii kept every posted key on the template record except the ones consumed to resolve the form.
     *
     * @param array<int|string, mixed> $body
     *
     * @return array<int|string, mixed>
     */
    public static function withoutFormKeys(array $body): array
    {
        unset($body['formId'], $body['site']);

        return $body;
    }

    /**
     * @return array{filename: string, mediaType: string, size: string}
     */
    public static function attachmentSummary(string $filename, string $mediaType, int $bytes): array
    {
        return [
            'filename' => $filename,
            'mediaType' => $mediaType,
            'size' => FileHelper::readableBytes($bytes),
        ];
    }

    /**
     * @param array<int|string, mixed> $post
     *
     * @return array{0: Form, 1: NotificationTemplate, 2: LoggerInterface}
     */
    private function extractVariables(array $post, Form $form, Request $request): array
    {
        $post = self::withoutFormKeys($post);

        $fakeData = $this->fakeDataProvider->generate($form, $request->getPreferredLanguage());
        $form->setFieldValues($fakeData);

        $submission = new Submission([
            'id' => 123456,
            'incrementalId' => 123,
            'uid' => '12345678-1234-1234-1234-123456789012',
            'token' => 'preview-token-'.sha1(uniqid()),
            'formId' => $form->getId(),
            'userId' => craftAuth()->id(),
            'ip' => '127.0.0.1',
            'dateCreated' => new \DateTime(),
            'siteId' => $form->getSiteId() ?? Sites::getCurrentSite()->id,
            'statusId' => $form->getSettings()->getGeneral()->defaultStatus,
        ]);
        $submission->title = Submission::generateTitle($submission, $form);
        $submission->setFormFieldValues($fakeData, true);
        $form->setSubmission($submission);

        $record = new NotificationTemplateRecord();
        $record->id = 'preview';
        $record->uid = 'preview';
        $record->formId = $form->getId();
        $record->pdfTemplateIds = $post['pdfTemplateIds'] ?? [];
        $record->setAttributes($this->postedContentProvider->convertPost($post));

        $template = NotificationTemplate::fromRecord($record);

        return [$form, $template, $this->loggerProvider->getLogger($template, $form)];
    }

    /**
     * Runs the callback with the posted site as the current site / language, restoring both afterwards.
     *
     * @param array<int|string, mixed> $post
     * @param callable(): mixed        $callback
     */
    private function withPostedSiteContext(array $post, callable $callback): mixed
    {
        $originalSite = Sites::getCurrentSite();
        $originalLanguage = app()->getLocale();

        $handle = self::parseSiteHandle($post);
        $site = $handle ? Sites::getSiteByHandle($handle) : null;

        try {
            if ($site) {
                Sites::setCurrentSite($site);
                app()->setLocale($site->language);
            }

            return $callback();
        } finally {
            Sites::setCurrentSite($originalSite);
            app()->setLocale($originalLanguage);
        }
    }
}
