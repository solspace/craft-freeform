<?php

namespace Solspace\Freeform\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Raw request body parsing for native POST endpoints.
 *
 * The Yii controllers read `Craft app->request->post()` / `getRawBody()`, which never trim or
 * null-ify values. Laravel's global `TrimStrings` / `ConvertEmptyStringsToNull` middleware would do
 * both to `$request->input()` (breaking notification bodies, API keys and cleared fields), so the
 * native write endpoints parse the untouched content instead.
 */
trait ReadsRequestBody
{
    /**
     * JSON bodies are decoded as-is; anything else is treated as `application/x-www-form-urlencoded`.
     * A body that is not a JSON object/array yields `[]`.
     *
     * @return array<int|string, mixed>
     */
    public static function parseBody(string $content, ?string $contentType): array
    {
        if ('' === trim($content)) {
            return [];
        }

        if (null !== $contentType && str_contains(strtolower($contentType), 'json')) {
            $decoded = json_decode($content, true);

            return \is_array($decoded) ? $decoded : [];
        }

        parse_str($content, $parsed);

        return $parsed;
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function body(Request $request): array
    {
        return self::parseBody($request->getContent(), $request->headers->get('Content-Type'));
    }
}
