<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Notifications\Parsers\HtmlTemplateParser;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationTemplateProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Codepack\MessageTemplateSamples;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoints — single notification template.
 *
 * Legacy Yii (`NotificationsController::actionGetOneTemplate`):
 *  `GET freeform/api/notifications/templates/get-default-metadata` → {@see self::defaults()}
 *  `GET freeform/api/notifications/templates/{id}` (numeric) → {@see self::show()}
 *
 * A template id that does not resolve is a 404 (legacy: fatal on `null->getFormId()`).
 * Still ActiveRecord ({@see NotificationTemplateRecord}) →.
 */
final class NotificationTemplateGetOneController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly NotificationTemplateProvider $templateProvider,
        private readonly HtmlTemplateParser $htmlTemplateParser,
        private readonly FormsService $formsService,
    ) {}

    public function defaults(): Response
    {
        $this->requireAccess();

        $record = NotificationTemplateRecord::createFormSpecific();
        $record->name = 'Notification';
        $record->handle = 'notification';

        $fields = $this->parseTwigValues($record->toArray());
        $fields['body'] = $fields['bodyHtml'];
        $fields['autoText'] = true;
        $fields['samples'] = [];
        foreach (MessageTemplateSamples::options('email') as $sampleId => $sample) {
            $fields['samples'][] = [
                'id' => $sampleId,
                'name' => Freeform::t($sample['name']),
                'fields' => $this->parseTwigValues(MessageTemplateSamples::formEmail($sampleId)),
            ];
        }

        return $this->serializedJson($fields);
    }

    public function show(Request $request, int $id): Response
    {
        $this->requireAccess();

        $template = $this->templateProvider->getNotificationTemplate($id);
        if (!$template) {
            throw new NotFoundHttpException('Notification template not found');
        }

        $site = $request->query('site');
        $formId = $template->getFormId();
        $form = null !== $formId
            ? $this->formsService->getFormById($formId, \is_string($site) ? $site : null)
            : null;

        $values = $this->parseTwigValues([
            'body' => $template->getBody(),
            'text' => $template->getTextBody(),
            'subject' => $template->getSubject(),
            'fromName' => $template->getFromName(),
            'fromEmail' => $template->getFromEmail(),
            'replyToName' => $template->getReplyToName(),
            'replyToEmail' => $template->getReplyToEmail(),
            'cc' => $template->getCc(),
            'bcc' => $template->getBcc(),
        ], $form);

        foreach ($values as $key => $value) {
            $template->{$key} = $value;
        }

        $template->autoText = true;

        return $this->serializedJson($template);
    }

    /**
     * Non-string values collapse to `''` before parsing (as legacy).
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, string>
     */
    private function parseTwigValues(array $values, ?Form $form = null): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = $this->htmlTemplateParser->fromTwig(\is_string($value) ? $value : '', $form);
        }

        return $values;
    }

    private function requireAccess(): void
    {
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS)) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }
}
