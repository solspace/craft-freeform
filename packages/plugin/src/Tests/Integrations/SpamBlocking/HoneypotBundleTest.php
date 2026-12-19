<?php

namespace Solspace\Freeform\Tests\Integrations\SpamBlocking;

use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Integrations\Single\Honeypot\EventListeners\HoneypotBundle;

#[CoversClass(HoneypotBundle::class)]
class HoneypotBundleTest extends TestCase
{
    #[DataProvider('browserFields')]
    public function testBrowserHoneypotStillRequiresAnExplicitBlankField(array $fields, string $contentType, bool $expected): void
    {
        $request = Request::create('/freeform/submit', 'POST', $fields, server: ['CONTENT_TYPE' => $contentType]);

        // Use the same normalization as a browser request through Laravel.
        (new ConvertEmptyStringsToNull())->handle($request, static fn (Request $request) => $request);
        $method = new \ReflectionMethod(HoneypotBundle::class, 'isBlankFormField');

        self::assertSame($expected, $method->invoke(null, $request, 'customHoneypot'));
    }

    public static function browserFields(): iterable
    {
        yield 'blank multipart field' => [['customHoneypot' => ''], 'multipart/form-data; boundary=test', true];

        yield 'blank urlencoded field' => [['customHoneypot' => ''], 'application/x-www-form-urlencoded', true];

        yield 'missing field' => [[], 'multipart/form-data; boundary=test', false];

        yield 'non-blank field' => [['customHoneypot' => 'unexpected'], 'multipart/form-data; boundary=test', false];

        yield 'array field' => [['customHoneypot' => ['']], 'multipart/form-data; boundary=test', false];

        yield 'null outside a form body' => [['customHoneypot' => null], 'application/json', false];
    }
}
