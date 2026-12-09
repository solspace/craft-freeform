<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Submit;

use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Submit\SubmitController;

#[CoversClass(SubmitController::class)]
class SubmitControllerTest extends TestCase
{
    public function testCollectFieldErrorsSkipsEmpty(): void
    {
        $bad = new class {
            public function getHandle(): string
            {
                return 'email';
            }

            public function hasErrors(): bool
            {
                return true;
            }

            public function getErrors(): array
            {
                return ['Required'];
            }
        };
        $good = new class {
            public function getHandle(): string
            {
                return 'name';
            }

            public function hasErrors(): bool
            {
                return false;
            }

            public function getErrors(): array
            {
                return [];
            }
        };

        $this->assertSame(['email' => ['Required']], SubmitController::collectFieldErrors([$bad, $good]));
    }

    public function testResolveStorageSecret(): void
    {
        $this->assertSame('s3cret', SubmitController::resolveStorageSecret('s3cret'));
        $this->assertNull(SubmitController::resolveStorageSecret(null));
        $this->assertNull(SubmitController::resolveStorageSecret(''));
        $this->assertNull(SubmitController::resolveStorageSecret(['x']));
    }

    public function testResolveQuickSaveTokenReusesClientTokenOrMintsPrefixed(): void
    {
        $generate = static fn () => 'abc123';

        $this->assertSame('qs-existing', SubmitController::resolveQuickSaveToken('qs-existing', $generate));
        $this->assertSame('qs-abc123', SubmitController::resolveQuickSaveToken(null, $generate));
        $this->assertSame('qs-abc123', SubmitController::resolveQuickSaveToken('', $generate));
        $this->assertSame('qs-abc123', SubmitController::resolveQuickSaveToken(['x'], $generate));
    }

    public function testSafeRefererRejectsForeignHost(): void
    {
        if (!class_exists(Response::class)) {
            $this->markTestSkipped('symfony/http-foundation not installed in this test environment (available on Craft 6).');
        }

        $this->assertSame(
            '/',
            SubmitController::safeReferer('https://evil.example/x', 'forms.example'),
        );
        $this->assertSame(
            'https://forms.example/thanks',
            SubmitController::safeReferer('https://forms.example/thanks', 'forms.example'),
        );
    }
}
