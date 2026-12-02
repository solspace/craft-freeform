<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Solspace\Freeform\Bundles\Rules\RuleProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RequiresFormAccess;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Native Craft 6 CP endpoints — form rules.
 *
 * `GET freeform/api/native/forms/{formId}/rules` → {@see self::index()}
 * `GET freeform/api/native/forms/{formId}/rules/notifications` → {@see self::notifications()}
 * `GET freeform/api/native/forms/{formId}/rules/integrations` → {@see self::integrations()}
 *
 * Mirror Yii {@see RulesController}: serializer
 * context `['groups' => 'builder']`, the (possibly null) form is passed straight to {@see RuleProvider}.
 */
final class FormRulesController
{
    use RequiresFormAccess;
    use RespondsWithSerializedJson;

    public const SERIALIZER_CONTEXT = ['groups' => 'builder'];

    public function __construct(
        private readonly FormsService $forms,
        private readonly RuleProvider $ruleProvider,
    ) {}

    public function index(int $formId): Response
    {
        $this->requireFormAccess($formId);

        return $this->respond($this->ruleProvider->getFormRules($this->forms->getFormById($formId)));
    }

    public function notifications(int $formId): Response
    {
        $this->requireFormAccess($formId);

        return $this->respond($this->ruleProvider->getFormNotificationRules($this->forms->getFormById($formId)));
    }

    public function integrations(int $formId): Response
    {
        $this->requireFormAccess($formId);

        return $this->respond($this->ruleProvider->getFormIntegrationRules($this->forms->getFormById($formId)));
    }

    private function respond(mixed $content): Response
    {
        return $this->serializedJson($content, null, self::SERIALIZER_CONTEXT);
    }
}
