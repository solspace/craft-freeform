<?php

namespace Solspace\Freeform\Tests\Library\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[CoversClass(ReturnUrlPolicy::class)]
class ReturnUrlPolicyTest extends TestCase
{
    #[TestWith(["\n /thanks?reference=a%2Bb#details \t", '/thanks?reference=a%2Bb#details'])]
    #[TestWith(['thanks?time=12:30', 'thanks?time=12:30'])]
    #[TestWith(['HTTPS://Example.test:443/thanks', 'https://example.test/thanks'])]
    #[TestWith(['//Example.test:8080/thanks', '//example.test:8080/thanks'])]
    #[TestWith(['https://[::1]:8443/thanks', 'https://[::1]:8443/thanks'])]
    #[TestWith(['https://bücher.test/thanks', 'https://xn--bcher-kva.test/thanks'])]
    #[TestWith(['https://', null])]
    #[TestWith(['//', null])]
    #[TestWith(['mailto:help@example.test', null])]
    #[TestWith(["/first\n/second", null])]
    #[TestWith(['folder\page', null])]
    #[TestWith([null, null])]
    public function testValidatesRedirectDestination(?string $source, ?string $expected): void
    {
        self::assertSame($expected, ReturnUrlPolicy::validateDestination($source));
    }

    #[TestWith([true, 'https://events.example/registered/123'])]
    #[TestWith([false, '/thank-you?id=123'])]
    public function testCheckboxBranchesKeepTheirConfiguredDestinations(bool $registered, string $expected): void
    {
        $source = <<<'TWIG'
            {% if submission.registered.value %}
                https://events.example/registered/{{ submission.id }}
            {% else %}
                /thank-you?id={{ submission.id }}
            {% endif %}
            TWIG;
        $twig = new Environment(new ArrayLoader(['redirect' => $source]));
        $output = $twig->render('redirect', ['submission' => ['registered' => ['value' => $registered], 'id' => 123]]);

        self::assertFalse(ReturnUrlPolicy::analyze($source)['dynamic']);
        self::assertSame($expected, ReturnUrlPolicy::validateRendered($output, $source, '', null));
    }

    public function testTernaryAndConcatenationInferBothOrigins(): void
    {
        $source = '{{ registered ? "https://events.example/register/" ~ submission.id : "https://info.example/thanks" }}';

        self::assertSame(['https://events.example', 'https://info.example'], ReturnUrlPolicy::analyze($source)['origins']);
        self::assertSame('https://info.example/thanks', ReturnUrlPolicy::validateRendered('https://info.example/thanks', $source, '', null));
        self::assertNull(ReturnUrlPolicy::validateRendered('https://other.example/thanks', $source, '', null));
    }

    public function testLegacySourceCanKeepRenderingUntilItChangesOrIsReviewed(): void
    {
        $source = 'https://{{ region }}.example/thank-you';
        $fingerprint = hash('sha256', $source);
        $rendered = 'https://events.example/thank-you';

        self::assertTrue(ReturnUrlPolicy::analyze($source)['dynamic']);
        self::assertSame($rendered, ReturnUrlPolicy::validateRendered($rendered, $source, '', $fingerprint));
        self::assertNull(ReturnUrlPolicy::validateRendered('ftp://events.example/thank-you', $source, '', $fingerprint));
        self::assertNull(ReturnUrlPolicy::validateRendered($rendered, $source.'?from=form', '', $fingerprint));
        self::assertNull(ReturnUrlPolicy::validateRendered($rendered, $source, '', null));
        self::assertSame($rendered, ReturnUrlPolicy::validateRendered($rendered, $source, 'https://events.example', null));
    }

    public function testKnownPathCannotSelectAnExternalOrigin(): void
    {
        $source = '/thanks/{{ submission.id }}';

        self::assertFalse(ReturnUrlPolicy::analyze($source)['dynamic']);
        self::assertSame('/thanks/123', ReturnUrlPolicy::validateRendered('/thanks/123', $source, '', null));
        self::assertNull(ReturnUrlPolicy::validateRendered('https://events.example/thanks', $source, '', null));
    }

    public function testAllowlistAcceptsOriginsAndRejectsFullUrls(): void
    {
        self::assertSame(
            ['https://events.example', 'http://info.example:8080'],
            ReturnUrlPolicy::parseAllowedOrigins(" https://Events.example:443/\r\nhttp://info.example:8080\nhttps://events.example"),
        );
        self::assertNull(ReturnUrlPolicy::parseAllowedOrigins('https://events.example/thank-you'));
        self::assertNull(ReturnUrlPolicy::parseAllowedOrigins('https://events.example?registered=1'));
    }
}
