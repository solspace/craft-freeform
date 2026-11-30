<?php

namespace Solspace\Freeform\Tests\Integrations\SpamBlocking;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\SpamBlocking\CleanTalk\CleanTalk;
use Solspace\Freeform\Integrations\SpamBlocking\OOPSpam\OOPSpam;

/**
 * @coversNothing
 */
class RemoteSpamFilterTest extends TestCase
{
    #[DataProvider('verdicts')]
    public function testDistinguishesSpamFromMissingVerdicts(string $provider, array $result, ?bool $expected): void
    {
        $filter = $this->getMockBuilder($provider)->disableOriginalConstructor()->onlyMethods(['post'])->getMock();
        $filter->expects(self::once())->method('post')->willReturn(new Response(200, [], json_encode($result)));
        $form = $this->createStub(Form::class);
        $signals = [
            'content' => 'Test submission',
            'email' => 'example@example.test',
            'ip' => '127.0.0.1',
            'userAgent' => 'Tests',
            'referrer' => 'https://example.test/contact',
        ];

        self::assertSame($expected, (new \ReflectionMethod($provider, 'check'))->invoke($filter, $form, 'test-key', $signals));
    }

    public static function verdicts(): iterable
    {
        yield 'CleanTalk accepts' => [CleanTalk::class, ['allow' => 1], false];

        yield 'CleanTalk rejects' => [CleanTalk::class, ['allow' => 0], true];

        yield 'CleanTalk inactive account' => [CleanTalk::class, ['allow' => 0, 'account_status' => 0], null];

        yield 'CleanTalk missing verdict' => [CleanTalk::class, ['account_status' => 1], null];

        yield 'OOPSpam below threshold' => [OOPSpam::class, ['Score' => 2], false];

        yield 'OOPSpam at threshold' => [OOPSpam::class, ['Score' => 3], true];

        yield 'OOPSpam malformed score' => [OOPSpam::class, ['Score' => 7], null];
    }
}
