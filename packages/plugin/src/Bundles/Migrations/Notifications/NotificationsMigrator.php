<?php

namespace Solspace\Freeform\Bundles\Migrations\Notifications;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\Form\FormNotificationRecord;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\Notifications\NotificationFilesService;
use Solspace\Freeform\Services\SettingsService;

class NotificationsMigrator
{
    public function __construct(
        private SettingsService $settings,
        private NotificationFilesService $filesService,
    ) {}

    public function migrate(bool $removeDbNotifications = false, ?array $templateIds = null): bool
    {
        $settings = $this->settings->getSettingsModel();
        if (!$settings->getAbsoluteEmailTemplateDirectory()) {
            return false;
        }

        $filesEnabled = Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE !== $settings->emailTemplateStorageType;
        if ($removeDbNotifications && !$filesEnabled) {
            return false;
        }

        $idToFilenameMap = [];
        $query = NotificationTemplateRecord::find()->where(['formId' => null]);
        if (null !== $templateIds) {
            $query->andWhere(['id' => $templateIds]);
        }
        $dbNotifications = $query->all();
        if (null !== $templateIds && (!$templateIds || \count($dbNotifications) !== \count($templateIds))) {
            return false;
        }
        foreach ($dbNotifications as $notification) {
            if (!self::canConvert($notification)) {
                return false;
            }
        }
        foreach ($dbNotifications as $notification) {
            $attributes = $notification->getAttributes();
            unset($attributes['id']);

            $file = new NotificationTemplateRecord();
            $file->setAttributes($attributes, false);
            if (!$this->filesService->save($file, replaceExisting: false)) {
                return false;
            }

            $idToFilenameMap[(int) $notification->id] = $file->filepath;
        }

        if (!$filesEnabled || !$idToFilenameMap) {
            return true;
        }

        DB::transaction(function () use ($idToFilenameMap, $removeDbNotifications, $settings): void {
            $this->changeFormOccurrences($idToFilenameMap);
            if ($removeDbNotifications) {
                $defaults = $settings->defaults->notifications;
                $defaultIds = array_filter([
                    $defaults->admin->template->value,
                    $defaults->conditional->template->value,
                    $defaults->emailField->template->value,
                    $defaults->userSelect->template->value,
                ], 'is_numeric');
                // Settings can be managed in configuration. Keep originals used by notification defaults.
                $idsToDelete = array_diff(array_keys($idToFilenameMap), $defaultIds);
                NotificationTemplateRecord::deleteAll(['id' => $idsToDelete]);
            }
        });

        return true;
    }

    public static function canConvert(NotificationTemplateRecord $notification): bool
    {
        if (!$notification->allowAdvancedTwig) {
            return false;
        }
        foreach (NotificationTemplateTwig::EMAIL_FIELDS as $field) {
            if (NotificationTemplateTwig::isBasic($notification->getAttribute($field))) {
                return false;
            }
        }

        return true;
    }

    private function changeFormOccurrences(array $idToFilenameMap): void
    {
        foreach (FormNotificationRecord::find()->each() as $record) {
            $metadata = JsonHelper::decode($record->metadata);
            $changed = false;
            $template = $metadata->template ?? null;
            if (is_numeric($template) && isset($idToFilenameMap[(int) $template])) {
                $metadata->template = $idToFilenameMap[(int) $template];
                $changed = true;
            }

            foreach ((array) ($metadata->recipientMapping ?? []) as $mapping) {
                $template = $mapping->template ?? null;
                if (is_numeric($template) && isset($idToFilenameMap[(int) $template])) {
                    $mapping->template = $idToFilenameMap[(int) $template];
                    $changed = true;
                }
            }

            if ($changed) {
                $this->updateMetadata($record, $metadata);
            }
        }

        foreach (FormPageRecord::find()->each() as $record) {
            $metadata = JsonHelper::decode($record->metadata);
            $template = $metadata->buttons->notificationTemplate ?? null;
            if (is_numeric($template) && isset($idToFilenameMap[(int) $template])) {
                $metadata->buttons->notificationTemplate = $idToFilenameMap[(int) $template];
                $this->updateMetadata($record, $metadata);
            }
        }
    }

    private function updateMetadata(FormNotificationRecord|FormPageRecord $record, object $metadata): void
    {
        $updated = $record::updateAll(
            ['metadata' => json_encode($metadata, \JSON_THROW_ON_ERROR)],
            ['id' => $record->id, 'metadata' => $record->metadata],
        );

        if (1 !== $updated) {
            throw new \RuntimeException('Form settings changed during notification template conversion. Retry the conversion.');
        }
    }
}
