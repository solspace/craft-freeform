<?php

namespace Solspace\Freeform\Library\Cp;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationTypesProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Notifications\Types\Admin\Admin;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;
use Solspace\Freeform\Notifications\Types\Dynamic\Dynamic;
use Solspace\Freeform\Notifications\Types\EmailField\EmailField;
use Solspace\Freeform\Services\FormIconService;
use Solspace\Freeform\Services\FormsService;

final class BuilderTemplateUsage
{
    public const TYPE_BADGES = [
        Admin::class => ['icon' => 'user-shield', 'fill' => 'blue'],
        Conditional::class => ['icon' => 'code-branch', 'fill' => 'amber'],
        Dynamic::class => ['icon' => 'list-check', 'fill' => 'violet'],
        EmailField::class => ['icon' => 'envelope', 'fill' => 'teal'],
    ];

    public function __construct(
        private FormsService $forms,
        private NotificationTypesProvider $types,
        private FormIconService $icons,
    ) {}

    public function readableForms(): array
    {
        $forms = $this->forms->getAllFormNames(orderByName: true);
        $access = Freeform::PERMISSION_FORMS_ACCESS;
        if (PermissionHelper::checkPermission($access)) {
            return $forms;
        }

        return array_intersect_key($forms, array_flip(PermissionHelper::getNestedPermissionIds($access)));
    }

    public function formAppearance(array $formIds, bool $withIcons = true): array
    {
        if (!$formIds) {
            return [];
        }

        $formAppearance = [];
        foreach ($this->forms->getFormQuery()
            ->select(['forms.id', 'forms.metadata'])
            ->whereIntegerInRaw('forms.id', $formIds)
            ->get() as $form) {
            $general = JsonHelper::decode($form->metadata)->general ?? null;
            $color = $general->color ?? null;
            $icon = $general->icon ?? null;
            $formAppearance[$form->id] = [
                'color' => \is_string($color) && preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $color) ? $color : null,
                'icon' => $withIcons && \is_string($icon) ? $this->icons->getMarkup($icon) : null,
            ];
        }

        return $formAppearance;
    }

    public function notifications(array $formIds): array
    {
        if (!$formIds) {
            return [];
        }

        $typeNames = [];
        foreach ($this->types->getTypes() as $type) {
            $typeNames[$type->className] = Freeform::t($type->name);
        }

        $records = DB::table('freeform_forms_notifications')
            ->whereIntegerInRaw('formId', $formIds)
            ->orderBy('id')
            ->get(['formId', 'uid', 'class', 'enabled', 'metadata'])
        ;
        $usage = [];
        foreach ($records as $record) {
            $typeName = $typeNames[$record->class] ??= class_basename($record->class);
            $metadata = json_decode((string) $record->metadata, true);
            foreach (self::templateIds(\is_array($metadata) ? $metadata : []) as $id) {
                $usage[$id][$record->formId][] = [
                    'uid' => $record->uid,
                    'type' => $record->class,
                    'typeName' => $typeName,
                    'name' => $metadata['name'] ?? $typeName,
                    'enabled' => (bool) $record->enabled,
                ];
            }
        }

        return $usage;
    }

    public function saveAndContinue(array $formIds): array
    {
        if (!$formIds) {
            return [];
        }

        $pages = DB::table('freeform_forms_pages')
            ->whereIntegerInRaw('formId', $formIds)
            ->orderBy('order')
            ->get(['formId', 'label', 'metadata'])
        ;
        $usage = [];
        foreach ($pages as $page) {
            $buttons = json_decode((string) $page->metadata, true)['buttons'] ?? [];
            $id = self::normalizeTemplateId($buttons['notificationTemplate'] ?? null);
            if (null !== $id) {
                $usage[$id][$page->formId][] = [
                    'name' => Freeform::t('Save & Continue on {page}', ['page' => $page->label]),
                    'enabled' => !empty($buttons['save']),
                ];
            }
        }

        return $usage;
    }

    /** @return list<int|string> */
    public static function templateIds(array $metadata): array
    {
        $ids = [$metadata['template'] ?? null];
        foreach ((array) ($metadata['recipientMapping'] ?? []) as $mapping) {
            $ids[] = $mapping['template'] ?? null;
        }

        $references = [];
        foreach ($ids as $value) {
            $id = self::normalizeTemplateId($value);
            if (null !== $id) {
                $references[$id] = $id;
            }
        }

        return array_values($references);
    }

    private static function normalizeTemplateId(mixed $value): int|string|null
    {
        if ((!\is_int($value) && !\is_string($value)) || '' === $value) {
            return null;
        }

        return is_numeric($value) ? (int) $value : $value;
    }
}
