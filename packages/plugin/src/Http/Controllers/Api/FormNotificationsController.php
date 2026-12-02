<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsProvider;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationTemplateProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RequiresFormAccess;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Serialization\Normalizers\IdentificationNormalizer;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Native Craft 6 CP endpoints — form notifications.
 *
 * `GET freeform/api/native/forms/{formId}/notifications` → {@see self::index()}
 * `GET freeform/api/native/forms/{formId}/notifications/templates` → {@see self::templates()}
 *
 * Mirror Yii {@see NotificationsController}
 * (`actionGet` / `actionGetTemplates`): a missing form yields `[]`, not a 404.
 */
final class FormNotificationsController
{
    use RequiresFormAccess;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
        private readonly NotificationsProvider $notificationsProvider,
        private readonly NotificationTemplateProvider $notificationTemplateProvider,
    ) {}

    public function index(int $formId): Response
    {
        $this->requireFormAccess($formId);

        $form = $this->forms->getFormById($formId);
        if (!$form) {
            return $this->jsonPayload([]);
        }

        return $this->serializedJson(
            $this->notificationsProvider->getByForm($form),
            null,
            [IdentificationNormalizer::NORMALIZE_TO_IDENTIFICATORS => true],
        );
    }

    public function templates(int $formId): Response
    {
        $this->requireFormAccess($formId);

        $form = $this->forms->getFormById($formId);
        if (!$form) {
            return $this->jsonPayload([]);
        }

        return $this->serializedJson(
            $this->notificationTemplateProvider->getFormTemplates($form->getId()),
            null,
            [],
        );
    }
}
