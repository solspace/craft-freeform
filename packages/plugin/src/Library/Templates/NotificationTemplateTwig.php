<?php

namespace Solspace\Freeform\Library\Templates;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\TwigHelper;
use Solspace\Freeform\Library\Persistence\Record;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Twig\Error\Error as TwigError;

final class NotificationTemplateTwig
{
    public const ATTRIBUTE = 'allowAdvancedTwig';
    public const EMAIL_FIELDS = ['subject', 'fromEmail', 'fromName', 'replyToEmail', 'replyToName', 'cc', 'bcc', 'bodyHtml', 'bodyText', 'presetAssets'];
    public const WRAPPER_FIELDS = ['content'];

    private const BASIC_MARKER = '{#freeform:basic#}';

    public static function requestedChange(array $post): ?bool
    {
        if (!\array_key_exists(self::ATTRIBUTE, $post)) {
            return null;
        }
        if (!PermissionHelper::isAdmin()) {
            throw new AccessDeniedHttpException(Freeform::t('Only administrators can change advanced Twig.'));
        }

        return match ($post[self::ATTRIBUTE]) {
            true, 1, '1' => true,
            false, 0, '0', '' => false,
            default => throw new BadRequestHttpException(Freeform::t('Choose whether to allow advanced Twig.')),
        };
    }

    public static function isBasic(?string $source): bool
    {
        return null !== $source && str_contains($source, self::BASIC_MARKER);
    }

    public static function canEditAdvancedSource(): bool
    {
        return PermissionHelper::isAdmin() || Freeform::getInstance()->settings->getSettingsModel()->allowDelegatedAdvancedTwigEditing;
    }

    public static function editorSource(?string $source): ?string
    {
        return null === $source ? null : str_replace(self::BASIC_MARKER, '', $source);
    }

    public static function canEditField(?string $source): bool
    {
        if (null === $source || self::isBasic($source)) {
            return true;
        }
        if (preg_match('/(?:^|[\s,;])\$\w+/', $source) || (preg_match('/\{[{%#]/', $source) && preg_match('/\b(?:craft|currentUser)\b/', $source))) {
            return false;
        }

        try {
            FormTemplateTwig::validate($source);

            return true;
        } catch (TwigError) {
            return false;
        }
    }

    public static function editorContext(Record $record, array $fields, bool $file = false): array
    {
        $advanced = !$file && (bool) $record->getAttribute(self::ATTRIBUTE);
        $canEditAdvanced = !$advanced || self::canEditAdvancedSource();
        $source = $readOnly = [];

        foreach ($fields as $field) {
            $value = $record->getAttribute($field);
            $source[$field] = \is_string($value) && !$file ? self::editorSource($value) : $value;
            $readOnly[$field] = !$canEditAdvanced && \is_string($value) && !self::canEditField($value);
        }

        return [
            'allowAdvancedTwig' => $advanced,
            'twigSource' => $source,
            'twigReadOnly' => $readOnly,
            'canChangeAdvancedTwig' => PermissionHelper::isAdmin(),
        ];
    }

    public static function prepare(Record $record, array $fields, array $post, ?bool $advancedTwig): bool
    {
        $wasAdvanced = (bool) $record->getAttribute(self::ATTRIBUTE);
        $advancedTwig ??= $wasAdvanced;
        $record->setAttribute(self::ATTRIBUTE, $advancedTwig);
        $canEditAdvanced = !$advancedTwig || self::canEditAdvancedSource();

        foreach ($fields as $field) {
            $saved = $record->getAttribute($field);
            $value = \array_key_exists($field, $post) ? $post[$field] : self::editorSource($saved);
            if (null !== $value && !\is_string($value)) {
                throw new BadRequestHttpException(Freeform::t('Enter the template source as text.'));
            }

            $source = self::editorSource($value);
            $unchanged = str_replace(["\r\n", "\r"], "\n", (string) $source)
                === str_replace(["\r\n", "\r"], "\n", (string) self::editorSource($saved));
            if ($advancedTwig && $unchanged) {
                continue;
            }
            if (!$canEditAdvanced) {
                if (!self::canEditField($saved)) {
                    $record->addError($field, Freeform::t('Only administrators can edit this advanced Twig source.'));

                    continue;
                }
                // Asset IDs are JSON. A Twig comment would change how they are decoded.
                if (null !== $source && '' !== $source && ('presetAssets' !== $field || TwigHelper::isTwigValue($source))) {
                    $source = self::BASIC_MARKER.$source;
                }
            }

            $record->setAttribute($field, $source);
        }

        return $record->errors()->isEmpty() && self::validate($record, $fields, $advancedTwig);
    }

    public static function validate(Record $record, array $fields, bool $advancedTwig): bool
    {
        foreach ($fields as $field) {
            $source = $record->getAttribute($field);
            if (null === $source || ($advancedTwig && !self::isBasic($source))) {
                continue;
            }
            // Craft's configured sender aliases are resolved explicitly by the mailer.
            if (\in_array($field, ['fromEmail', 'fromName', 'replyToEmail'], true) && self::isSenderDefault($field, self::editorSource($source))) {
                continue;
            }

            try {
                FormTemplateTwig::validate($source);
            } catch (TwigError $exception) {
                $message = $exception->getRawMessage();
                $line = $exception->getTemplateLine();
                $record->addError($field, $line > 0 && str_contains($source, "\n")
                    ? Freeform::t('{message} Line {line}.', ['message' => $message, 'line' => $line])
                    : $message);
            }
        }

        return $record->errors()->isEmpty();
    }

    public static function isSenderDefault(string $field, string $source): bool
    {
        $generalKey = match ($field) {
            'fromName' => 'systemName',
            'fromEmail' => 'systemEmail',
            'replyToEmail' => 'systemReplyToEmail',
        };

        return 1 === preg_match('/\A{{\s*(?:general\.'.$generalKey.'|craft\.app\.projectConfig\.get\([\'"]email\.'.$field.'[\'"]\))\s*}}\z/', $source);
    }
}
