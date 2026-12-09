<?php

namespace Solspace\Freeform\Tests\Library\Helpers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Helpers\ResponseHelper;

#[CoversClass(ResponseHelper::class)]
class ResponseHelperTest extends TestCase
{
    public function testSetContentSecurityPolicyAccumulatesSources(): void
    {
        $helper = new ResponseHelper();
        $helper->setContentSecurityPolicy('default-src', '*');
        $helper->setContentSecurityPolicy('script-src', 'https://test.com', 'https://com.com');
        $helper->setContentSecurityPolicy('script-src', 'third.com');

        $rules = (new \ReflectionClass(ResponseHelper::class))->getStaticPropertyValue('rules');

        self::assertSame(['*'], $rules['default-src']);
        self::assertSame(['https://test.com', 'https://com.com', 'third.com'], $rules['script-src']);
    }
}
