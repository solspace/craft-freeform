<?php

namespace Solspace\Freeform\Library\Exceptions;

use Solspace\Freeform\Library\Helpers\FormSavePayloadGuard;

/**
 * Thrown by {@see FormSavePayloadGuard} when a form save
 * payload must be refused. The code is the HTTP status (403 or 400).
 */
class FormSaveRejectedException extends \RuntimeException
{
    public static function forbidden(string $message): self
    {
        return new self($message, 403);
    }

    public static function badRequest(string $message): self
    {
        return new self($message, 400);
    }
}
