<?php

namespace Solspace\Freeform\Library\FileUploads;

use craft\web\Request;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Twig\Error\Error as TwigError;

final class UploadLocationTwig
{
    public const SETTING = 'allowAdvancedUploadLocationTwig';

    public static function render(string $source, Form $form, bool $advanced): string
    {
        if ($advanced && !BasicTwig::isBasic($source)) {
            return \Craft::$app->view->renderString($source, ['form' => $form]);
        }

        $userId = \Craft::$app->getUser()->getId();

        return FormTemplateTwig::render($source, [
            'form' => $form,
            'currentUser' => null === $userId ? null : ['id' => $userId],
        ], strictVariables: true);
    }

    public static function canChangeSetting(): bool
    {
        $request = \Craft::$app->request;

        return $request instanceof Request && $request->getIsCpRequest() && \Craft::$app->getUser()->getIsAdmin();
    }

    public static function supports(string $type): bool
    {
        return is_a($type, FileUploadField::class, true) || is_a($type, TableField::class, true);
    }

    public static function validateBuilder(PersistFormEvent $event): array
    {
        $payload = $event->getPayload();
        $fields = array_filter(
            $payload->layout->fields ?? [],
            static fn ($field) => isset($field->uid, $field->typeClass) && self::supports($field->typeClass),
        );
        if (!$fields) {
            return [];
        }

        $existing = $event->getFormId() ? FormFieldRecord::find()
            ->select(['uid', 'type', self::SETTING])
            ->where(['formId' => $event->getFormId(), 'uid' => array_column($fields, 'uid')])
            ->indexBy('uid')
            ->all() : [];
        $admin = self::canChangeSetting();
        $errors = [];

        foreach ($fields as $field) {
            $uid = $field->uid;
            $requested = $field->properties->{self::SETTING} ?? null;
            $record = $existing[$uid] ?? null;
            $enabled = $record && $record->type === $field->typeClass && (bool) $record->allowAdvancedUploadLocationTwig;
            $table = is_a($field->typeClass, TableField::class, true);
            $handle = $table ? 'tableLayout' : 'defaultUploadLocation';

            if (null !== $requested && !\is_bool($requested)) {
                $errors[$uid][$handle] = [Freeform::t('Choose whether to allow advanced Twig for the upload location.')];

                continue;
            }
            if (!$admin && true === $requested && !$enabled) {
                $errors[$uid][$handle] = [Freeform::t('Only admins can enable advanced Twig for an upload location.')];

                continue;
            }
            if (($admin ? $requested : null) ?? $enabled) {
                continue;
            }

            $variants = [$field->properties ?? new \stdClass()];
            foreach ($payload->translations ?? [] as $translation) {
                $variants[] = $translation->fields->{$uid} ?? new \stdClass();
            }
            foreach ($variants as $properties) {
                $paths = $table ? self::getTableUploadLocations($properties->tableLayout ?? []) : [$properties->defaultUploadLocation ?? null];
                foreach ($paths as $path) {
                    if (null === $path || '' === $path) {
                        continue;
                    }

                    try {
                        if (!\is_string($path)) {
                            throw new \InvalidArgumentException();
                        }
                        FormTemplateTwig::validate($path);
                    } catch (\InvalidArgumentException|TwigError) {
                        $errors[$uid][$handle] = [Freeform::t('Use standard variables in the upload location or have an admin enable advanced Twig. Check translated locations as well.')];
                    }
                }
            }
        }

        return $errors;
    }

    public static function getTableUploadLocations(array $columns): array
    {
        $paths = [];
        foreach ($columns as $column) {
            $column = (array) $column;
            if (TableField::COLUMN_TYPE_FILE === ($column['type'] ?? null)) {
                $paths[] = ((array) ($column['metadata'] ?? []))['uploadLocation'] ?? null;
            }
        }

        return $paths;
    }

    public static function sourceChanged(string $fieldType, array $saved, array $posted): bool
    {
        if (is_a($fieldType, TableField::class, true)) {
            return AdvancedTwig::sourceChanged(
                self::getTableUploadLocations((array) ($saved['tableLayout'] ?? [])),
                self::getTableUploadLocations((array) ($posted['tableLayout'] ?? [])),
            );
        }

        return AdvancedTwig::sourceChanged($saved['defaultUploadLocation'] ?? null, $posted['defaultUploadLocation'] ?? null);
    }
}
