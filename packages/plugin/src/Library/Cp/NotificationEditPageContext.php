<?php

namespace Solspace\Freeform\Library\Cp;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\Eloquent\PdfTemplateRepository;
use Solspace\Freeform\Models\Settings;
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

        // Keep a saved Twig asset expression intact when the form posts asset selections.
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

    public static function sharedStorageTypes(Settings $settings): array
    {
        if (Settings::EMAIL_TEMPLATE_METHOD_FORM === $settings->emailTemplateMethod) {
            return [];
        }

        return match ($settings->emailTemplateStorageType) {
            Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE => [Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE],
            Settings::EMAIL_TEMPLATE_STORAGE_TYPE_FILES => [Settings::EMAIL_TEMPLATE_STORAGE_TYPE_FILES],
            Settings::EMAIL_TEMPLATE_STORAGE_TYPE_BOTH => [Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE, Settings::EMAIL_TEMPLATE_STORAGE_TYPE_FILES],
            default => [],
        };
    }

    public static function editableStorageTypes(Settings $settings): array
    {
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_NOTIFICATIONS_MANAGE)) {
            return [];
        }

        $types = self::sharedStorageTypes($settings);
        if (!$settings->allowFileTemplateEdit || !$settings->getAbsoluteEmailTemplateDirectory()
            || (!PermissionHelper::isAdmin() && !$settings->allowDelegatedAdvancedTwigEditing)) {
            $types = array_values(array_diff($types, [Settings::EMAIL_TEMPLATE_STORAGE_TYPE_FILES]));
        }

        return $types;
    }

    public static function sharedFilePath(string $name, array $editableTypes, bool $unique): string
    {
        if ($unique && \in_array(Settings::EMAIL_TEMPLATE_STORAGE_TYPE_FILES, $editableTypes, true)
            && !str_contains($name, '/') && !str_contains($name, '\\')) {
            return 'freeform/notifications/shared/files/'.rawurlencode($name);
        }

        return 'freeform/notifications/shared';
    }

    /**
     * Hide the asset picker for saved Twig expressions. File metadata can also contain a list of expressions.
     */
    public static function showPresetAssets(bool $isFileBased, mixed $presetAssets): bool
    {
        if (!$isFileBased) {
            return !\is_string($presetAssets);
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
