<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Concerns;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\FormGroupsMutationsController;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\TranslatesYiiExceptions;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[CoversClass(TranslatesYiiExceptions::class)]
#[CoversClass(AuthorizesFreeformRequests::class)]
class TranslatesYiiExceptionsTest extends TestCase
{
    #[RunInSeparateProcess]
    #[TestWith([403, 'nope'])]
    #[TestWith([400, 'bad'])]
    public function testLegacyHttpExceptionsKeepTheirStatus(int $status, string $message): void
    {
        $type = 'yii\web\HttpException';
        if (!class_exists($type)) {
            class_alias(LegacyHttpExceptionFixture::class, $type);
        }
        $exception = new $type($status, $message);

        $translated = FormGroupsMutationsController::translateYiiException($exception);

        self::assertInstanceOf(HttpException::class, $translated);
        self::assertSame($status, $translated->getStatusCode());
        self::assertSame($message, $translated->getMessage());
        self::assertSame($exception, $translated->getPrevious());
    }

    public function testOtherExceptionsAreReturnedUnchanged(): void
    {
        $exception = new \RuntimeException('boom');

        $this->assertSame($exception, FormGroupsMutationsController::translateYiiException($exception));
    }

    public function testPermissionIsGlobalOrNested(): void
    {
        $this->assertTrue(FormGroupsMutationsController::isPermissionGranted(true, false));
        $this->assertTrue(FormGroupsMutationsController::isPermissionGranted(false, true));
        $this->assertFalse(FormGroupsMutationsController::isPermissionGranted(false, false));
    }
}

class LegacyHttpExceptionFixture extends \RuntimeException
{
    public function __construct(public readonly int $statusCode, string $message)
    {
        parent::__construct($message);
    }
}
