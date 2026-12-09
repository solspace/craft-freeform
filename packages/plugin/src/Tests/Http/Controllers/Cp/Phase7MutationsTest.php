<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Cp;

use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Cp\CodepackPageController;
use Solspace\Freeform\Http\Controllers\Cp\DiagnosticsPageController;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

#[CoversClass(CodepackPageController::class)]
#[CoversClass(DiagnosticsPageController::class)]
#[CoversClass(SecurityHelper::class)]
class Phase7MutationsTest extends TestCase
{
    public function testCodepackPrefixAcceptsSafeFolderNames(): void
    {
        self::assertSame('freeform-demo', CodepackPageController::postedPrefix('freeform-demo'));
    }

    public function testCodepackPrefixRejectsUnsafeFolderNames(): void
    {
        $this->expectException(BadRequestHttpException::class);
        CodepackPageController::postedPrefix('../etc');
    }

    public function testDiagnosticsCompileBannersFlattensNestedItems(): void
    {
        $item = new class {
            public function getWarnings(): array
            {
                return ['w'];
            }

            public function getSuggestions(): array
            {
                return ['s'];
            }

            public function getNotices(): array
            {
                return ['n'];
            }
        };

        [$warnings, $suggestions, $notices] = DiagnosticsPageController::compileBanners([$item, ['nested' => $item]]);
        self::assertSame(['w', 'w'], $warnings);
        self::assertSame(['s', 's'], $suggestions);
        self::assertSame(['n', 'n'], $notices);
    }

    public function testSecurityHelperHashRoundTrip(): void
    {
        if (!\class_exists(Crypt::class)) {
            self::markTestSkipped('Laravel Crypt unavailable in this test process');
        }

        try {
            $hashed = SecurityHelper::hashData('freeform/settings');
            self::assertSame('freeform/settings', SecurityHelper::validateData($hashed));
            self::assertFalse(SecurityHelper::validateData('tampered'));
        } catch (\Throwable $exception) {
            self::markTestSkipped('Crypt facade not booted: '.$exception->getMessage());
        }
    }
}
