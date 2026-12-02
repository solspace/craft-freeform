<?php

namespace Solspace\Freeform\Library\Submissions;

use yii\web\BadRequestHttpException;

class ReplyValidationException extends BadRequestHttpException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
