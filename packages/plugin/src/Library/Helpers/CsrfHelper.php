<?php

namespace Solspace\Freeform\Library\Helpers;

class CsrfHelper
{
    /**
     * @param null|string $expected CSRF token; defaults to {@see csrf_token()}
     */
    public static function validateToken(mixed $submitted, ?string $expected = null): bool
    {
        $expected ??= csrf_token();

        return \is_string($submitted)
            && '' !== $submitted
            && \is_string($expected)
            && '' !== $expected
            && hash_equals($expected, $submitted);
    }
}
