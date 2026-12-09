<?php

namespace Solspace\Freeform\Tests\Library\Submissions;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Submissions\ReplyMessageDefaults;

#[CoversClass(ReplyMessageDefaults::class)]
class ReplyMessageDefaultsTest extends TestCase
{
    public function testSubjectUsesTheSubmissionTitleAsPlainText(): void
    {
        $subject = ReplyMessageDefaults::prepareSubject(
            'Re: @SUBJECT. Contact mail@subject.test for @subjectLine.',
            "Shipping\r\n & returns",
        );

        self::assertSame('Re: Shipping & returns. Contact mail@subject.test for @subjectLine.', $subject);
    }

    public function testSubjectFallsBackToManualEntryWhenTheTitleIsMissing(): void
    {
        self::assertSame('', ReplyMessageDefaults::prepareSubject('Re: @subject', " \r\n"));
        self::assertSame('Thanks for reaching out', ReplyMessageDefaults::prepareSubject(' Thanks for reaching out ', ''));
    }

    public function testLongExpandedSubjectFitsTheComposerLimit(): void
    {
        $subject = ReplyMessageDefaults::prepareSubject('Re: @subject', str_repeat('é', 300));

        self::assertSame('Re: '.str_repeat('é', 250).'…', $subject);
    }

    public function testNormalizesWhitespaceAndSubstitutesNameAliases(): void
    {
        $result = ReplyMessageDefaults::prepare(
            "\r\n Hello @FIRSTNAME, \r\n   Thanks for reaching out. \r\n \r\n",
            "\n Thanks,  \n\n\n  Support team \n\n",
            [['handle' => 'firstName', 'label' => 'First Name', 'value' => 'Alex']],
        );

        self::assertSame(['greeting' => "Hello Alex,\nThanks for reaching out.", 'signature' => "Thanks,\n\nSupport team"], $result);
    }

    public function testSkipsGreetingWhenNameIsUnavailableAndKeepsPlainTextSignature(): void
    {
        $result = ReplyMessageDefaults::prepare('Hello @name,', '  <Support> {{ team }}  ', []);

        self::assertSame(['greeting' => '', 'signature' => '<Support> {{ team }}'], $result);
    }

    public function testLeavesEmailAddressesAndUnrecognizedAliasesInLiteralText(): void
    {
        $result = ReplyMessageDefaults::prepare(
            '@name. Email help@name.test or see @nameTag.',
            '',
            [['handle' => 'name', 'label' => 'Name', 'value' => 'Alex Rivera']],
        );

        self::assertSame('Alex Rivera. Email help@name.test or see @nameTag.', $result['greeting']);
    }
}
