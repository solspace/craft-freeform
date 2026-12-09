<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Concerns;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\FormGroupsMutationsController;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\TranslatesYiiExceptions;
use Symfony\Component\HttpKernel\Exception\HttpException;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;

#[CoversClass(TranslatesYiiExceptions::class)]
#[CoversClass(AuthorizesFreeformRequests::class)]
class TranslatesYiiExceptionsTest extends TestCase
{
    public function testYiiHttpExceptionsKeepTheirStatus(): void
    {
        if (!class_exists(HttpException::class) || !class_exists(\yii\web\HttpException::class)) {
            $this->markTestSkipped('symfony/http-kernel or yii2 is not installed.');
        }

        $translated = FormGroupsMutationsController::translateYiiException(new ForbiddenHttpException('nope'));

        $this->assertInstanceOf(HttpException::class, $translated);
        $this->assertSame(403, $translated->getStatusCode());
        $this->assertSame('nope', $translated->getMessage());

        $translated = FormGroupsMutationsController::translateYiiException(new BadRequestHttpException('bad'));
        $this->assertSame(400, $translated->getStatusCode());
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
