<?php

namespace Solspace\Freeform\Http\Controllers\Concerns;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Some remaining Yii-facing call sites still throw `yii\web\HttpException` subclasses.
 * Native controllers re-throw them as Symfony HTTP exceptions with the same status so Laravel renders
 * the intended 400/403/404 instead of a 500. Services/helpers that already throw Symfony HTTP
 * exceptions pass through unchanged.
 */
trait TranslatesYiiExceptions
{
    /**
     * Anything that is not a `yii\web\HttpException` is returned unchanged.
     */
    public static function translateYiiException(\Throwable $exception): \Throwable
    {
        if (!class_exists(\yii\web\HttpException::class)) {
            return $exception;
        }

        if ($exception instanceof \yii\web\HttpException) {
            return new HttpException($exception->statusCode, $exception->getMessage(), $exception);
        }

        return $exception;
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    protected function translatingYiiExceptions(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $exception) {
            throw self::translateYiiException($exception);
        }
    }
}
