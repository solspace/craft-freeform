<?php

namespace Solspace\Freeform\Library\Templates;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\MailerService;
use Twig\Error\Error as TwigError;

/**
 * A saved basic source carries its rendering mode with it when copied,
 * translated, or exported. Only the restricted renderer may evaluate it.
 */
final class BasicTwig
{
    private const PREFIX = '{#freeform:basic#}';

    public static function isBasic(string $source): bool
    {
        return str_contains($source, self::PREFIX);
    }

    public static function editorSource(?string $source): ?string
    {
        return null === $source ? null : str_replace(self::PREFIX, '', $source);
    }

    public static function isProtected(?string $source): bool
    {
        return null !== $source && !self::isBasic($source)
            && (AdvancedTwig::containsTwig($source) || self::containsEnvironmentReference($source));
    }

    public static function requiresAdvancedTemplateEditing(?string $source, string $context = 'sandbox'): bool
    {
        return self::isProtected($source) && (
            self::containsEnvironmentReference($source)
            || [] !== TwigDiagnostics::analyze($source, $context, checkDependencies: true)
        );
    }

    /**
     * Preserve identical stored values, even when the editor sees only their content.
     * Validate changed basic source before storing it with its rendering mode.
     */
    public static function prepare(
        ?string $saved,
        ?string $requested,
        bool $canEditAdvanced,
        bool $forceBasic = false,
        ?string $templateContext = null,
    ): ?string {
        $requested = self::editorSource($requested);
        if (!AdvancedTwig::sourceChanged(self::editorSource($saved), $requested)) {
            return $saved ?? $requested;
        }
        if ($canEditAdvanced) {
            return $requested;
        }

        $requiresAdvanced = null === $templateContext
            ? self::isProtected($saved)
            : self::requiresAdvancedTemplateEditing($saved, $templateContext);
        if ($requiresAdvanced) {
            // HTML textareas and code editors may remove outer whitespace.
            // Keep the original source bytes when the editor posts them back.
            if (null !== $requested && !AdvancedTwig::sourceChanged(trim($saved), trim($requested))) {
                return $saved;
            }

            throw new \DomainException(AdvancedTwig::EDIT_DENIED);
        }
        if (null === $requested || '' === $requested) {
            return $requested;
        }

        self::validate($requested, $templateContext);

        return $forceBasic || AdvancedTwig::containsTwig($requested) || self::isProtected($requested)
            ? self::PREFIX.$requested
            : $requested;
    }

    /** @return list<string> */
    public static function getSandboxErrors(string $source, string $context = 'sandbox', bool $includeLineNumbers = true): array
    {
        $diagnostics = TwigDiagnostics::analyze($source, $context, checkDependencies: true);
        if ($diagnostics) {
            return array_map(
                static function (array $diagnostic) use ($includeLineNumbers): string {
                    $message = str_replace('`', '"', $diagnostic['message']);

                    return $includeLineNumbers
                        ? Freeform::t('Line {line}. {message}', ['line' => $diagnostic['line'], 'message' => $message])
                        : $message;
                },
                $diagnostics,
            );
        }

        try {
            self::validateSyntax($source, $context);
        } catch (\DomainException $exception) {
            return [$exception->getMessage()];
        }

        return [];
    }

    public static function prepareTree(mixed $saved, mixed $requested, bool $canEditAdvanced): mixed
    {
        if (!\is_array($requested) && !$requested instanceof \stdClass) {
            if (!\is_string($saved) && !$canEditAdvanced && self::containsProtected($saved)) {
                throw new \DomainException(AdvancedTwig::EDIT_DENIED);
            }
            if (null === $requested || \is_string($requested)) {
                return self::prepare(\is_string($saved) ? $saved : null, $requested, $canEditAdvanced);
            }
            if (!$canEditAdvanced && self::containsProtected($saved)) {
                throw new \DomainException(AdvancedTwig::EDIT_DENIED);
            }

            return $requested;
        }
        if (!$canEditAdvanced && \is_string($saved) && self::isProtected($saved)) {
            throw new \DomainException(AdvancedTwig::EDIT_DENIED);
        }
        $savedByLabel = [];
        foreach ((array) $saved as $name => $source) {
            $savedByLabel[\is_string($name) ? self::editorSource($name) : $name] = [$name, $source];
        }

        $prepared = [];
        foreach ((array) $requested as $name => $source) {
            [$savedName, $savedSource] = $savedByLabel[$name] ?? [null, null];
            unset($savedByLabel[$name]);
            if (\is_string($name) && AdvancedTwig::containsTwig($name)) {
                $name = self::prepare($savedName, $name, $canEditAdvanced);
            }
            $prepared[$name] = self::prepareTree($savedSource, $source, $canEditAdvanced);
        }

        if (!$canEditAdvanced) {
            foreach ($savedByLabel as [$name, $source]) {
                if (self::containsProtected($name) || self::containsProtected($source)) {
                    throw new \DomainException(AdvancedTwig::EDIT_DENIED);
                }
            }
        }

        return $requested instanceof \stdClass ? (object) $prepared : $prepared;
    }

    public static function editorValues(mixed $value): mixed
    {
        if (\is_array($value)) {
            $values = [];
            foreach ($value as $key => $item) {
                $values[\is_string($key) ? self::editorSource($key) : $key] = self::editorValues($item);
            }

            return $values;
        }
        if ($value instanceof \stdClass) {
            return (object) self::editorValues((array) $value);
        }

        return \is_string($value) ? self::editorSource($value) : $value;
    }

    private static function validate(string $source, ?string $templateContext = null): void
    {
        self::validateSyntax($source, $templateContext);
        if (null !== $templateContext) {
            $warnings = TwigDiagnostics::analyze($source, $templateContext, checkDependencies: true);
            if ($warnings) {
                throw new \DomainException($warnings[0]['message']);
            }
        }
    }

    private static function validateSyntax(string $source, ?string $templateContext): void
    {
        $usesSenderDefault = \in_array($templateContext, ['fromEmail', 'fromName', 'replyToEmail'], true)
            && MailerService::usesCraftSenderDefault($templateContext, $source);
        if ($usesSenderDefault) {
            return;
        }

        try {
            FormTemplateTwig::validate($source);
        } catch (TwigError $exception) {
            throw new \DomainException(FormTemplateTwig::formatError($exception), previous: $exception);
        }
    }

    private static function containsProtected(mixed $value): bool
    {
        if (\is_array($value) || $value instanceof \stdClass) {
            foreach ((array) $value as $key => $part) {
                if (self::containsProtected($key) || self::containsProtected($part)) {
                    return true;
                }
            }

            return false;
        }

        return \is_string($value) && self::isProtected($value);
    }

    private static function containsEnvironmentReference(string $source): bool
    {
        return 1 === preg_match('/(?:^|[\s,;])\$\w+/', $source);
    }
}
