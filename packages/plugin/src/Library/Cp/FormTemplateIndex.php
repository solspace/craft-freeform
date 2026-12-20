<?php

namespace Solspace\Freeform\Library\Cp;

use Illuminate\Http\Request;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Notifications\NotificationDatabaseService;

final class FormTemplateIndex
{
    public function __construct(
        private FormsService $forms,
        private NotificationDatabaseService $templates,
        private BuilderTemplateUsage $builderUsage,
        private NotificationTemplateAssetUsage $assetUsage,
    ) {}

    public function variables(Request $request): array
    {
        $access = Freeform::PERMISSION_FORMS_ACCESS;
        $hasFormsAccess = PermissionHelper::checkPermission($access);
        $readableForms = $this->builderUsage->readableForms();

        $templates = array_filter(
            $this->templates->getAllFormSpecific(),
            static fn (NotificationTemplateRecord $record) => isset($readableForms[$record->formId]),
        );
        $formIds = array_map(static fn (NotificationTemplateRecord $record) => $record->formId, $templates);
        $forms = array_intersect_key($readableForms, array_flip($formIds));
        $editableForms = $hasFormsAccess ? array_flip($this->forms->getAllowedFormIds()) : [];

        $usage = $this->builderUsage->notifications(array_keys($forms));
        $assetNames = $this->assetUsage->assignedNames($templates);

        $filters = [];
        foreach (['search', 'form', 'type', 'usage'] as $filter) {
            $value = $request->query->getString($filter);
            $filters[$filter] = trim($value);
        }

        $rows = [];
        $usedTypes = [];
        foreach ($templates as $template) {
            $references = $usage[$template->id][$template->formId] ?? [];
            foreach ($references as $reference) {
                $usedTypes[$reference['type']] = $reference['typeName'];
            }

            $form = $forms[$template->formId];
            $assets = NotificationTemplateAssetUsage::references($template, $assetNames);
            if (self::matches($template, $form, $references, $assets, $filters)) {
                $rows[] = [
                    'id' => $template->id,
                    'name' => $template->name,
                    'formName' => $form,
                    'formId' => $template->formId,
                    'includesAttachments' => $template->isIncludeAttachmentsEnabled(),
                    'assets' => $assets,
                    'canOpenBuilder' => isset($editableForms[$template->formId]),
                    'usage' => $references,
                ];
            }
        }
        usort($rows, static fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']) ?: strnatcasecmp($a['formName'], $b['formName']));
        natcasesort($usedTypes);

        return [
            'templates' => $rows,
            'filters' => $filters,
            'forms' => $forms,
            'formAppearance' => $this->builderUsage->formAppearance(array_keys($forms)),
            'types' => $usedTypes,
            'typeBadges' => BuilderTemplateUsage::TYPE_BADGES,
            'hasTemplates' => [] !== $templates,
        ];
    }

    private static function matches(NotificationTemplateRecord $template, string $form, array $references, array $assets, array $filters): bool
    {
        if ('' !== $filters['form'] && (string) $template->formId !== $filters['form']) {
            return false;
        }

        $matchesType = static fn (array $reference) => '' === $filters['type'] || $reference['type'] === $filters['type'];
        $matching = array_filter($references, $matchesType);
        $matchesUsage = match ($filters['usage']) {
            'enabled' => (bool) array_filter($matching, static fn (array $reference) => $reference['enabled']),
            'disabled' => (bool) array_filter($matching, static fn (array $reference) => !$reference['enabled']),
            'unused' => [] === $references && '' === $filters['type'],
            default => '' === $filters['type'] || [] !== $matching,
        };

        if (!$matchesUsage || '' === $filters['search']) {
            return $matchesUsage;
        }

        $searchable = implode(' ', [
            $template->name,
            $template->handle,
            $form,
            $assets['wrapperName'],
            ...array_values($assets['pdfNames']),
            ...array_column($references, 'name'),
            ...array_column($references, 'typeName'),
        ]);

        return false !== mb_stripos($searchable, $filters['search']);
    }
}
