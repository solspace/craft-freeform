<?php

namespace Solspace\Freeform\Library\Cp;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Models\Eloquent\PdfTemplateRepository;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\PdfTemplateRecord;

/**
 * Template variables of the `freeform/notifications/edit` CP page.
 * Shared by the Yii `AbstractNotificationsController::renderEditForm()` and the native
 * `Http\Controllers\Cp\NotificationsPageController`, so both stacks render identical pages.
 */
final class NotificationEditPageContext
{
    /**
     * @param string $type `database` or `files`
     *
     * @return array<string, mixed>
     */
    public static function variables(NotificationTemplateRecord $record, string $title, string $type): array
    {
        $presetAssets = $record->getPresetAssets();

        // Show Preset Assets field by default, but when we are using a file-based template, we do extra checks
        $showPresetAssets = self::showPresetAssets($record->isFileBasedTemplate(), $presetAssets);

        [$resolved, $pdfTemplates] = PdfTemplateRepository::gate()->attempt(
            static fn (PdfTemplateRepository $repository): array => $repository->namesById(),
            __METHOD__,
        );
        if (!$resolved) {
            $pdfTemplates = PdfTemplateRecord::find()
                ->select('name')
                ->orderBy('sortOrder')
                ->indexBy('id')
                ->column()
            ;
        }

        $wrappers = ['' => Freeform::t('None')];
        foreach (Freeform::getInstance()->notificationWrappers->getAll() as $wrapperRecord) {
            $wrappers[$wrapperRecord->id] = $wrapperRecord->name;
        }

        return [
            'notification' => $record,
            'title' => $title,
            'type' => $type,
            'showPresetAssets' => $showPresetAssets,
            'pdfTemplateOptions' => $pdfTemplates,
            'wrappers' => $wrappers,
        ];
    }

    /**
     * File-based templates hide the Preset Assets field when its value is a Twig expression instead of a list of
     * numeric asset ids (a hidden field holds the value instead).
     */
    public static function showPresetAssets(bool $isFileBased, mixed $presetAssets): bool
    {
        if (!$isFileBased) {
            return true;
        }

        if (!\is_array($presetAssets)) {
            return false;
        }

        if (0 === \count($presetAssets)) {
            return true;
        }

        return \count(array_filter($presetAssets, 'is_numeric')) > 0;
    }
}
