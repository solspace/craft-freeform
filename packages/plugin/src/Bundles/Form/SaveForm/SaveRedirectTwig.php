<?php

namespace Solspace\Freeform\Bundles\Form\SaveForm;

final class SaveRedirectTwig
{
    public const SETTING = 'allowAdvancedSaveRedirectTwig';
    public const LABEL = 'Allow advanced Craft Twig in Save & Continue redirects';

    private const PLACEHOLDER = '/(?<!\{)(?:\{\{\s*(?:object\.)?(token|key|form\.handle)\s*\}\}|\{\s*(?:object\.)?(token|key|form\.handle)\s*\})(?!\})/';

    public static function requiresAdvancedTwig(string $template): bool
    {
        // Existing Craft object templates can use backticks to quote braced text.
        if (str_contains($template, '`') && str_contains($template, '{')) {
            return true;
        }

        $remaining = preg_replace(self::PLACEHOLDER, '', $template);

        return 1 === preg_match('/\{(?:\{|%|#)|(?<!\{)\{\s*\w+[^\{]*?\}/', $remaining);
    }

    public static function render(string $template, array $values): string
    {
        return preg_replace_callback(
            self::PLACEHOLDER,
            static fn (array $match): string => rawurlencode($values[$match[2] ?? $match[1]]),
            trim($template),
        );
    }
}
