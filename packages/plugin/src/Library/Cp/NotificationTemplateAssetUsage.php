<?php

namespace Solspace\Freeform\Library\Cp;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Notifications\NotificationDatabaseService;
use Solspace\Freeform\Services\Notifications\NotificationFilesService;
use Solspace\Freeform\Services\Notifications\NotificationWrappersService;

final class NotificationTemplateAssetUsage
{
    public function __construct(
        private NotificationDatabaseService $database,
        private NotificationFilesService $files,
        private FormsService $forms,
        private NotificationWrappersService $wrappers,
        private BuilderTemplateUsage $builderUsage,
    ) {}

    /** @param 'pdfs'|'wrappers' $kind */
    public function assignments(string $kind): array
    {
        $formNames = $this->builderUsage->readableForms();
        $editableForms = PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_ACCESS)
            ? array_flip($this->forms->getAllowedFormIds())
            : [];

        $canReadShared = PermissionHelper::checkPermission(Freeform::PERMISSION_NOTIFICATIONS_ACCESS);
        $editableTypes = $canReadShared
            ? NotificationEditPageContext::editableStorageTypes(Freeform::getInstance()->settings->getSettingsModel())
            : [];
        $records = $canReadShared ? [...$this->database->getAll(false), ...$this->files->getAll(false)] : [];
        $notifications = $records ? $this->builderUsage->notifications(array_keys($formNames)) : [];
        $saveAndContinue = $records ? $this->builderUsage->saveAndContinue(array_keys($formNames)) : [];
        foreach ($this->database->getAllFormSpecific() as $record) {
            if (isset($formNames[$record->formId])) {
                $records[] = $record;
            }
        }

        $assignments = [];
        $referencingForms = [];
        foreach ($records as $record) {
            $assetIds = 'wrappers' === $kind ? array_filter([$record->getWrapperId()]) : self::pdfIds($record);
            if (!$assetIds) {
                continue;
            }

            $formId = $record->formId;
            $isFile = null !== $record->filepath;
            $templateId = $record->filepath ?? $record->id;
            $usedBy = $formId
                ? [$formId => $formNames[$formId]]
                : array_intersect_key($formNames, ($notifications[$templateId] ?? []) + ($saveAndContinue[$templateId] ?? []));
            $referencingForms += $usedBy;
            $storage = $isFile ? Settings::EMAIL_TEMPLATE_STORAGE_TYPE_FILES : Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE;
            $entry = [
                'name' => $record->name,
                'formId' => $formId,
                'forms' => $usedBy,
                'storage' => $storage,
                'editId' => !$formId && \in_array($storage, $editableTypes, true)
                    ? ($isFile ? rawurlencode($record->filepath) : $record->id)
                    : null,
            ];
            foreach ($assetIds as $id) {
                $assignments[$id][] = $entry;
            }
        }
        $formAppearance = $this->builderUsage->formAppearance(array_keys($referencingForms), withIcons: false);
        foreach ($assignments as $id => $entries) {
            foreach ($entries as &$entry) {
                $forms = [];
                foreach ($entry['forms'] as $formId => $formName) {
                    $forms[] = [
                        'id' => $formId,
                        'name' => $formName,
                        'color' => $formAppearance[$formId]['color'] ?? '',
                        'canOpenBuilder' => isset($editableForms[$formId]),
                    ];
                }
                $entry['forms'] = $forms;
            }
            unset($entry);
            usort($entries, static fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));
            $assignments[$id] = $entries;
        }

        return $assignments;
    }

    /** @param array<NotificationTemplateRecord> $records */
    public function assignedNames(array $records): array
    {
        $assignments = self::countAssignments($records);
        $names = ['wrappers' => [], 'pdfs' => []];
        if ($assignments['wrappers']) {
            foreach ($this->wrappers->getAll() as $wrapper) {
                $names['wrappers'][$wrapper->id] = $wrapper->name;
            }
        }
        if ($assignments['pdfs']) {
            $pdfs = PdfTemplateRecord::find()
                ->select(['id', 'name'])
                ->where(['id' => array_keys($assignments['pdfs'])])
                ->all()
            ;
            foreach ($pdfs as $pdf) {
                $names['pdfs'][$pdf->id] = $pdf->name;
            }
        }

        return $names;
    }

    public static function references(NotificationTemplateRecord $record, array $names): array
    {
        $wrapperId = $record->getWrapperId();
        $pdfNames = [];
        foreach (self::pdfIds($record) as $id) {
            if (isset($names['pdfs'][$id])) {
                $pdfNames[$id] = $names['pdfs'][$id];
            }
        }

        return [
            'wrapperId' => $wrapperId,
            'wrapperName' => $names['wrappers'][$wrapperId] ?? null,
            'pdfNames' => $pdfNames,
        ];
    }

    /** @param iterable<NotificationTemplateRecord> $records */
    public static function countAssignments(iterable $records): array
    {
        $counts = ['wrappers' => [], 'pdfs' => []];
        foreach ($records as $record) {
            $wrapperId = $record->getWrapperId();
            if ($wrapperId) {
                $counts['wrappers'][$wrapperId] = ($counts['wrappers'][$wrapperId] ?? 0) + 1;
            }

            foreach (self::pdfIds($record) as $pdfId) {
                $counts['pdfs'][$pdfId] = ($counts['pdfs'][$pdfId] ?? 0) + 1;
            }
        }

        return $counts;
    }

    private static function pdfIds(NotificationTemplateRecord $record): array
    {
        return array_unique(array_map('intval', array_filter($record->getPdfTemplateIdList(), 'is_numeric')));
    }
}
