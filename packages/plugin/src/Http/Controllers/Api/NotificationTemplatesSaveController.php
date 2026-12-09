<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsPostedContentProvider;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\Api\ErrorCollection;
use Solspace\Freeform\Library\Helpers\NotificationTemplateNames;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\Notifications\BuilderNotificationAccess;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Native Craft 6 CP endpoint — create / edit a form-specific notification template.
 *
 * `POST freeform/api/native/notifications/templates`, the POST half of Yii
 * {@see NotificationsController::actionGetTemplates()}:
 *
 *  body has a truthy `id` → **edit** that record (200 + serialized record; 404 `{errors}` when missing,
 *    400 `{errors}` on validation failure)
 *  otherwise → **create** for `formId` (handle/name made unique per form; 200 + serialized
 *    {@see NotificationTemplate}; 405 `{errors}` on validation failure — the odd legacy code is kept)
 *
 * Twig conversion of the body fields is shared with Yii through
 * {@see NotificationsPostedContentProvider::convertPost()}.
 *
 * Behaviour differences vs Yii:
 *  Create without a positive integer `formId` is a 400 (Yii hit a `TypeError` → 500).
 *  The body is read raw (no trimming / null conversion) so bodies and handles are stored exactly as Yii did.
 *
 * Dependencies: `NotificationTemplateRecord` (ActiveRecord).
 */
final class NotificationTemplatesSaveController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly NotificationsPostedContentProvider $postedContentProvider,
    ) {}

    public function __invoke(Request $request): Response
    {
        $body = $this->body($request);

        $formId = self::parseFormId($body);
        $editing = null !== ($body['id'] ?? null);
        app(BuilderNotificationAccess::class)->requireForm($formId, $body['site'] ?? null, !$editing);
        unset($body['formId'], $body['site']);

        try {
            if ($editing) {
                $id = BuilderNotificationAccess::requireId($body['id']);
                unset($body['id']);

                return $this->edit($id, $formId, $body);
            }

            return $this->create($formId, $body);
        } catch (ApiException $exception) {
            return $this->apiErrorResponse($exception);
        }
    }

    /**
     * Yii: `if ($id = post('id'))`.
     *
     * @param array<int|string, mixed> $body
     */
    public static function isEdit(array $body): bool
    {
        return !empty($body['id']);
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
            throw new BadRequestHttpException('A form ID is required to create a notification template');
        }

        return $formId;
    }

    /**
     * Makes name + handle unique for the form and normalises `autoText`.
     *
     * @param array<string, mixed>   $post   converted post (see {@see NotificationsPostedContentProvider::convertPost()})
     * @param callable(string): bool $exists whether a handle is already taken for this form
     *
     * @return array<string, mixed>
     */
    public static function prepareCreateAttributes(array $post, callable $exists): array
    {
        [$post['name'], $post['handle']] = NotificationTemplateNames::unique(
            (string) ($post['name'] ?? ''),
            (string) ($post['handle'] ?? ''),
            $exists,
        );
        $post['autoText'] = (bool) ($post['autoText'] ?? false);

        return $post;
    }

    /**
     * @param array<int|string, mixed> $body
     */
    private function edit(int $id, int $formId, array $body): Response
    {
        $notification = NotificationTemplateRecord::findOne(['id' => $id, 'formId' => $formId]);
        if (!$notification) {
            throw new ApiException(404, (new ErrorCollection())->add('notification', 'name', ['Notification not found']));
        }

        $notification->setAttributes($this->postedContentProvider->convertPost($body));
        $notification->save();

        if ($notification->errors()->isNotEmpty()) {
            $errors = new ErrorCollection();
            foreach ($notification->getErrors() as $attribute => $errorList) {
                $errors->add('notification', $attribute, $errorList);
            }

            throw new ApiException(400, $errors);
        }

        return $this->serializedJson($notification);
    }

    /**
     * @param array<int|string, mixed> $body
     */
    private function create(int $formId, array $body): Response
    {
        $post = self::prepareCreateAttributes(
            $this->postedContentProvider->convertPost($body),
            static fn (string $handle): bool => NotificationTemplateRecord::find()
                ->where(['formId' => $formId, 'handle' => $handle])
                ->exists(),
        );

        $record = NotificationTemplateRecord::create();
        $record->formId = $formId;
        $record->setAttributes($post);
        $record->autoText = $post['autoText'];
        $record->save();

        if ($record->getErrors()) {
            throw new ApiException(405, (new ErrorCollection())->fromRecord('notification', $record));
        }

        return $this->serializedJson(NotificationTemplate::fromRecord($record));
    }
}
