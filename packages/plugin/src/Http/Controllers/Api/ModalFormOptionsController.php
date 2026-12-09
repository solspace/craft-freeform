<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Solspace\Freeform\Attributes\Form\Type;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Services\Form\TypesService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Services\StatusesService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Native Craft 6 CP endpoint — options for the legacy form-create modal.
 *
 * `GET freeform/api/native/modal/forms/options` mirrors Yii {@see ModalController::actionOptions()}
 * (`freeform/api/modal/forms/options`): `PERMISSION_FORMS_ACCESS`, then `{types, statuses, templates, ajax}`
 * where `templates` is `{native, custom, success, default}` (native sample templates are hidden unless
 * `defaults.includeSampleTemplates` is on). Payload shaping is extracted into pure static helpers.
 *
 * `freeform/api/modal/forms` (→ the forms list) is **not** re-routed: it resolves to the same Yii list action as
 * `freeform/api/forms`, whose native twin (`GET …/native/forms`) already exists.
 *
 * Dependencies: `SettingsService` template discovery + settings model, `Freeform::getInstance()`.
 */
final class ModalFormOptionsController
{
    use AuthorizesFreeformRequests;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly TypesService $formTypes,
        private readonly StatusesService $statuses,
        private readonly SettingsService $settings,
        private readonly FormsService $forms,
    ) {}

    public function __invoke(): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_ACCESS);

        return $this->jsonPayload(self::toPayload(
            $this->formTypes->getTypes(),
            array_values($this->statuses->getAllStatuses()),
            $this->settings->getSolspaceFormTemplates(),
            $this->settings->getCustomFormTemplates(),
            $this->settings->getSuccessTemplates(),
            (bool) $this->settings->getSettingsModel()->defaults->includeSampleTemplates,
            $this->forms->getDefaultFormattingTemplate(),
            $this->settings->isAjaxEnabledByDefault(),
        ));
    }

    /**
     * @param list<array<string, mixed>> $types    rows of `TypesService::getTypes()` (`class`, `name`, `properties`)
     * @param list<object>               $statuses
     * @param list<object>               $native   template objects exposing `getFileName()` / `getName()`
     * @param list<object>               $custom
     * @param list<object>               $success
     *
     * @return array{types: list<array<string, mixed>>, statuses: list<array<string, mixed>>, templates: array<string, mixed>, ajax: bool}
     */
    public static function toPayload(
        array $types,
        array $statuses,
        array $native,
        array $custom,
        array $success,
        bool $includeSampleTemplates,
        string $defaultTemplate,
        bool $ajax,
    ): array {
        return [
            'types' => self::mapTypes($types),
            'statuses' => self::mapStatuses($statuses),
            'templates' => [
                'native' => $includeSampleTemplates ? self::mapTemplates($native) : [],
                'custom' => self::mapTemplates($custom),
                'success' => self::mapTemplates($success),
                'default' => $defaultTemplate,
            ],
            'ajax' => $ajax,
        ];
    }

    /**
     * @param array<int|string, array<string, mixed>|Type> $types
     *
     * @return list<array{className: mixed, name: mixed, properties: mixed}>
     */
    public static function mapTypes(array $types): array
    {
        return array_values(array_map(
            static fn (array|Type $type): array => $type instanceof Type
                ? [
                    'className' => $type->class,
                    'name' => $type->name,
                    'properties' => property_exists($type, 'properties') ? $type->properties : [],
                ]
                : [
                    'className' => $type['class'],
                    'name' => $type['name'],
                    'properties' => $type['properties'] ?? [],
                ],
            $types,
        ));
    }

    /**
     * @param array<int|string, object> $statuses
     *
     * @return list<array{name: mixed, id: mixed, isDefault: mixed}>
     */
    public static function mapStatuses(array $statuses): array
    {
        return array_values(array_map(
            static fn (object $status): array => [
                'name' => $status->name,
                'id' => $status->id,
                'isDefault' => $status->isDefault,
            ],
            $statuses,
        ));
    }

    /**
     * @param array<int|string, object> $templates
     *
     * @return list<array{id: string, name: string}>
     */
    public static function mapTemplates(array $templates): array
    {
        return array_values(array_map(
            static fn (object $template): array => [
                'id' => $template->getFileName(),
                'name' => $template->getName(),
            ],
            $templates,
        ));
    }
}
