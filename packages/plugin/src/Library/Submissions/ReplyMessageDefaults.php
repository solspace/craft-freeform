<?php

namespace Solspace\Freeform\Library\Submissions;

class ReplyMessageDefaults
{
    public static function prepareSubject(string $template, string $submissionTitle): string
    {
        $title = self::singleLine($submissionTitle);
        $subject = preg_replace_callback(
            '/(?<![\p{L}\p{N}_.+-])@subject(?![\p{L}\p{N}_@-]|\.[\p{L}\p{N}])/iu',
            static fn (): string => $title,
            $template,
            count: $replacements,
        ) ?? '';

        if ('' === $title && $replacements) {
            return '';
        }

        $subject = self::singleLine($subject);

        return mb_strlen($subject) > 255 ? rtrim(mb_substr($subject, 0, 254)).'…' : $subject;
    }

    /** @return array{greeting: string, signature: string} */
    public static function prepare(string $greeting, string $signature, array $insertableValues): array
    {
        $values = array_change_key_case(array_column($insertableValues, 'value', 'handle'));
        $missingName = false;
        $greeting = preg_replace_callback(
            '/(?<![\p{L}\p{N}_.+-])@(name|firstName)(?![\p{L}\p{N}_@-]|\.[\p{L}\p{N}])/iu',
            static function (array $match) use ($values, &$missingName): string {
                $value = $values[strtolower($match[1])] ?? '';
                $missingName = $missingName || '' === $value;

                return preg_replace('/\s+/u', ' ', $value) ?? $value;
            },
            $greeting,
        ) ?? '';

        return [
            'greeting' => $missingName ? '' : self::trimText($greeting),
            'signature' => self::trimText($signature),
        ];
    }

    private static function trimText(string $value): string
    {
        $value = preg_replace('/\R/u', "\n", $value) ?? $value;
        $value = preg_replace('/^\h+|\h+$/mu', '', $value) ?? $value;

        return trim(preg_replace('/\n{3,}/', "\n\n", $value) ?? $value);
    }

    private static function singleLine(string $value): string
    {
        return trim(preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', $value) ?? $value);
    }
}
