<?php

namespace Solspace\Freeform\Bundles\Persistence;

use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\HtmlField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentTwigFieldInterface;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormNotificationRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\FormTranslationRecord;

final class FormTwigEditing
{
    public static function prepare(FormRecord $record, PersistFormEvent $event): int
    {
        $current = FormTwigScope::fromMetadata($record->metadata);
        $scopes = $current;
        $payload = $event->getPayload();
        $general = $payload->form->settings->general ?? null;
        foreach (FormTwigScope::cases() as $scope) {
            $setting = $scope->setting();
            $enabled = $scope->enabled($current);
            $posted = $general->{$setting} ?? $enabled;
            if ($posted === $enabled) {
                continue;
            }
            if (!$record->getIsNewRecord() && \is_bool($posted) && PermissionHelper::isAdmin()) {
                $scopes = $posted ? $scopes | $scope->value : $scopes & ~$scope->value;
            } else {
                $event->addErrorsToResponse('form', ['general' => [$setting => [Freeform::t('Only administrators can change this advanced Twig setting.')]]]);
            }
        }

        $canEdit = NotificationTemplateTwig::canEditAdvancedSource();
        self::prepareFields($record, $event, $scopes, $canEdit);
        self::prepareRecipients($record, $event, $scopes, $canEdit);

        return $scopes;
    }

    public static function prepareMappings(array $stored, array &$posted, bool $advanced, bool $canEdit): array
    {
        $errors = [];
        foreach ($posted as $handle => $rows) {
            if (!\is_array($rows) && !$rows instanceof \stdClass) {
                continue;
            }
            foreach ((array) $rows as $key => $row) {
                $row = (array) $row;
                if (FieldMapItem::TYPE_CUSTOM !== ($row['type'] ?? null) || !\is_string($row['value'] ?? null)) {
                    continue;
                }
                $previous = (array) (((array) ($stored[$handle] ?? []))[$key] ?? []);

                try {
                    $row['value'] = FormTwigScope::prepare(
                        FieldMapItem::TYPE_CUSTOM === ($previous['type'] ?? null) ? ($previous['value'] ?? null) : null,
                        $row['value'],
                        $advanced,
                        $canEdit,
                    );
                } catch (\DomainException $exception) {
                    $errors[$handle] = [Freeform::t($exception->getMessage())];

                    continue;
                }
                if ($rows instanceof \stdClass) {
                    $rows->{$key} = (object) $row;
                } else {
                    $rows[$key] = $row;
                }
            }
            $posted[$handle] = $rows;
        }

        return $errors;
    }

    private static function prepareFields(FormRecord $record, PersistFormEvent $event, int $scopes, bool $canEdit): void
    {
        $payload = $event->getPayload();
        $fields = (array) ($payload->layout->fields ?? []);
        $translations = (array) ($payload->translations ?? []);
        if (!$fields && !$translations) {
            return;
        }

        $stored = $record->getIsNewRecord() ? [] : FormFieldRecord::find()->where(['formId' => $record->id])->indexBy('uid')->all();
        $storedTranslations = [];
        if ($translations && !$record->getIsNewRecord()) {
            foreach (FormTranslationRecord::findAll(['formId' => $record->id]) as $translation) {
                $storedTranslations[$translation->siteId] = JsonHelper::decode($translation->translations, true)['fields'] ?? [];
            }
        }
        $fieldUids = array_column($fields, null, 'uid') + $stored;
        foreach ($fieldUids as $uid => $row) {
            $metadata = (array) JsonHelper::decode($stored[$uid]->metadata ?? null, true);
            $type = $row->typeClass ?? $stored[$uid]->type ?? '';
            $isHtml = is_a($type, HtmlField::class, true);
            $properties = $row->properties ?? null;
            $oldTwig = !empty($metadata['twig']);
            $newTwig = !empty($properties->twig ?? $oldTwig);

            $handles = [
                'placeholder' => FormTwigScope::FieldAttributes,
                'attributes' => FormTwigScope::FieldAttributes,
            ];
            if ($isHtml && $newTwig) {
                $handles['content'] = FormTwigScope::HtmlBlocks;
            }

            $prepare = static function (mixed $variant, array $saved) use ($uid, $handles, $event, $scopes, $canEdit, $oldTwig): void {
                if (!$variant instanceof \stdClass) {
                    return;
                }
                foreach ($handles as $handle => $scope) {
                    if (!property_exists($variant, $handle)) {
                        continue;
                    }
                    $advanced = $scope->enabled($scopes);
                    $previous = 'content' === $handle && !$oldTwig ? null : ($saved[$handle] ?? null);

                    try {
                        $variant->{$handle} = self::prepareTree($previous, $variant->{$handle}, $advanced, $canEdit);
                    } catch (\DomainException $exception) {
                        $event->addErrorsToResponse('fields', [$uid => [$handle => [Freeform::t($exception->getMessage())]]]);
                    }
                }
            };

            $prepare($properties, $metadata);
            foreach ($translations as $siteId => $translation) {
                $prepare($translation->fields->{$uid} ?? null, ($storedTranslations[$siteId][$uid] ?? []) + $metadata);
            }
            if (is_a($type, PaymentTwigFieldInterface::class, true)) {
                self::prepareFieldSetting($event, $uid, $properties, $metadata, $storedTranslations, PaymentFieldTwig::SETTING, ['description', 'productName', 'redirectSuccess', 'redirectFailed', 'redirectUrl'], $canEdit);
            }
            if (is_a($type, FileUploadField::class, true) || is_a($type, TableField::class, true)) {
                $handles = is_a($type, TableField::class, true) ? ['tableLayout'] : ['defaultUploadLocation'];
                self::prepareFieldSetting($event, $uid, $properties, $metadata, $storedTranslations, UploadLocationTwig::SETTING, $handles, $canEdit);
            }
        }
    }

    private static function prepareFieldSetting(PersistFormEvent $event, string $uid, ?\stdClass $properties, array $metadata, array $storedTranslations, string $setting, array $handles, bool $canEdit): void
    {
        $enabled = true === ($metadata[$setting] ?? false);
        $requested = $properties->{$setting} ?? $enabled;
        if (!\is_bool($requested) || ($requested !== $enabled && !PermissionHelper::isAdmin())) {
            $event->addErrorsToResponse('fields', [$uid => [$setting => [Freeform::t('Only administrators can change this advanced Twig setting.')]]]);

            return;
        }
        if ($properties) {
            $properties->{$setting} = $requested;
        }

        $prepare = static function (?\stdClass $incoming, array $saved) use ($event, $uid, $requested, $canEdit, $handles): void {
            foreach ($handles as $handle) {
                if (!isset($incoming->{$handle})) {
                    continue;
                }

                try {
                    if ('tableLayout' === $handle) {
                        foreach ($incoming->tableLayout as $index => $column) {
                            if (TableField::COLUMN_TYPE_FILE === ($column->type ?? null) && isset($column->metadata->uploadLocation)) {
                                $previous = $saved[$handle][$index]['metadata']['uploadLocation'] ?? null;
                                $column->metadata->uploadLocation = FormTwigScope::prepare($previous, $column->metadata->uploadLocation, $requested, $canEdit);
                            }
                        }
                    } else {
                        $incoming->{$handle} = FormTwigScope::prepare($saved[$handle] ?? null, $incoming->{$handle}, $requested, $canEdit);
                    }
                } catch (\DomainException $exception) {
                    $event->addErrorsToResponse('fields', [$uid => [$handle => [Freeform::t($exception->getMessage())]]]);
                }
            }
        };
        $prepare($properties, $metadata);
        foreach ($event->getPayload()->translations ?? [] as $siteId => $translation) {
            $prepare($translation->fields->{$uid} ?? null, ($storedTranslations[$siteId][$uid] ?? []) + $metadata);
        }
    }

    private static function prepareRecipients(FormRecord $record, PersistFormEvent $event, int $scopes, bool $canEdit): void
    {
        $notifications = $event->getPayload()->notifications ?? null;
        if (!$notifications) {
            return;
        }
        $existing = $record->getIsNewRecord() ? [] : FormNotificationRecord::find()->where(['formId' => $record->id])->indexBy('uid')->all();
        foreach ($notifications as $notification) {
            $saved = JsonHelper::decode($existing[$notification->uid]->metadata ?? null, true);
            foreach (['recipients', 'recipientMapping'] as $handle) {
                if (!isset($notification->{$handle})) {
                    continue;
                }

                try {
                    $notification->{$handle} = self::prepareRecipientTree(
                        $saved[$handle] ?? null,
                        $notification->{$handle},
                        FormTwigScope::ManualRecipients->enabled($scopes),
                        $canEdit,
                    );
                } catch (\DomainException $exception) {
                    $event->addErrorsToResponse('notifications', [$notification->uid => [$handle => [Freeform::t($exception->getMessage())]]]);
                }
            }
        }
    }

    private static function prepareRecipientTree(mixed $saved, mixed $posted, bool $advanced, bool $canEdit): mixed
    {
        if (!\is_array($posted) && !$posted instanceof \stdClass) {
            return $posted;
        }

        $stored = (array) $saved;
        $result = [];
        foreach ((array) $posted as $key => $value) {
            $result[$key] = match ($key) {
                'email' => FormTwigScope::prepare($stored[$key] ?? null, $value, $advanced, $canEdit),
                'recipients' => self::prepareRecipientTree($stored[$key] ?? null, $value, $advanced, $canEdit),
                default => is_numeric($key) ? self::prepareRecipientTree($stored[$key] ?? null, $value, $advanced, $canEdit) : $value,
            };
        }

        return $posted instanceof \stdClass ? (object) $result : $result;
    }

    private static function prepareTree(mixed $saved, mixed $posted, bool $advanced, bool $canEdit): mixed
    {
        if (!\is_array($posted) && !$posted instanceof \stdClass) {
            return FormTwigScope::prepare($saved, $posted, $advanced, $canEdit);
        }

        $stored = [];
        foreach ((array) $saved as $key => $value) {
            $stored[\is_string($key) ? BasicTwig::editorSource($key) : $key] = [$key, $value];
        }
        $result = [];
        foreach ((array) $posted as $key => $value) {
            $name = \is_string($key) ? BasicTwig::editorSource($key) : $key;
            [$savedKey, $savedValue] = $stored[$name] ?? [null, null];
            $newKey = FormTwigScope::prepare($savedKey, $key, $advanced, $canEdit);
            $result[$newKey] = self::prepareTree($savedValue, $value, $advanced, $canEdit);
        }

        return $posted instanceof \stdClass ? (object) $result : $result;
    }
}
