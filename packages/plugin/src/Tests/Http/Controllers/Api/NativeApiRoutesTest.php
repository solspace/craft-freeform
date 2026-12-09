<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;

#[CoversClass(NativeApiRoutes::class)]
class NativeApiRoutesTest extends TestCase
{
    public function testNativeApiFlagDefaultsOnAndParsesBooleans(): void
    {
        $previous = getenv(NativeApiRoutes::ENV_FLAG);

        try {
            putenv(NativeApiRoutes::ENV_FLAG);
            unset($_ENV[NativeApiRoutes::ENV_FLAG], $_SERVER[NativeApiRoutes::ENV_FLAG]);
            self::assertTrue(NativeApiRoutes::isEnabled());

            putenv(NativeApiRoutes::ENV_FLAG.'=1');
            self::assertTrue(NativeApiRoutes::isEnabled());

            putenv(NativeApiRoutes::ENV_FLAG.'=0');
            self::assertFalse(NativeApiRoutes::isEnabled());
        } finally {
            if (false === $previous) {
                putenv(NativeApiRoutes::ENV_FLAG);
            } else {
                putenv(NativeApiRoutes::ENV_FLAG.'='.$previous);
            }
        }
    }
}
