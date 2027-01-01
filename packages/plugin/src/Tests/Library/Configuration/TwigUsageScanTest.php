<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\TwigUsageScan;

#[CoversClass(TwigUsageScan::class)]
final class TwigUsageScanTest extends TestCase
{
    #[TestWith(['{{ general.systemEmail }}', 'fromEmail', 'notification'])]
    #[TestWith(['{{ general.time12 }}', 'bodyHtml', 'notification'])]
    #[TestWith(['{{ form.name|upper }}', 'subject', 'notification'])]
    #[TestWith(['/resume/{token}?key={{ object.key }}', 'saveRedirectUrl', 'resume'])]
    #[TestWith(['https://example.test/{{ form.handle }}', 'returnUrl', 'return'])]
    public function testSupportedSourcesAreClear(string $source, string $field, string $context): void
    {
        self::assertNull(TwigUsageScan::inspect($source, $field, $context));
    }

    #[TestWith(["Welcome\n{{ now }}", 'bodyHtml', 'notification', 2])]
    #[TestWith(['{{ general.time12 }}', 'returnUrl', 'return', 1])]
    #[TestWith(['/resume/{{ form.handle|upper }}', 'saveRedirectUrl', 'resume', 1])]
    #[TestWith(['https://{{ form.handle }}.example.test', 'returnUrl', 'return', 1])]
    #[TestWith(['{{ unfinished', 'message', 'export', 1])]
    public function testReportsReviewFindings(string $source, string $field, string $context, int $line): void
    {
        $finding = TwigUsageScan::inspect($source, $field, $context);

        self::assertSame($line, $finding['line']);
        self::assertStringNotContainsString($source, $finding['message']);
    }

    public function testAnUnfinishedReturnUrlExpressionReportsSyntaxBeforeOriginReview(): void
    {
        $finding = TwigUsageScan::inspect('/checkout/{{ form.handle', 'returnUrl', 'return');

        self::assertSame('review', $finding['issue']);
        self::assertSame('Twig expected a closing }} for this expression.', $finding['message']);
    }

    public function testExplainsAnUnclosedExpressionWithoutDisclosingItsSource(): void
    {
        $source = "Welcome\n{{ 'private sample value' 'another value' }}";

        $finding = TwigUsageScan::inspect($source, 'bodyHtml', 'notification');

        self::assertSame([
            'line' => 2,
            'message' => 'Twig expected a closing }} for this expression.',
            'issue' => 'review',
        ], $finding);
    }

    public function testEnvironmentReferencesPreventARestrictionRecommendation(): void
    {
        self::assertSame('advanced', TwigUsageScan::inspect('$QA_EMAIL_SUBJECT', 'subject', 'notification')['issue']);
        self::assertSame('advanced', TwigUsageScan::inspect('$QA_EXPORT_FILENAME', 'fileName', 'export')['issue']);
        self::assertNull(TwigUsageScan::inspect('$QA_SENDER', 'fromEmail', 'notification', senderDefault: '$QA_SENDER'));
    }

    public function testMalformedRecipientSettingsRemainVisibleToTheScanner(): void
    {
        $sources = new \ReflectionMethod(TwigUsageScan::class, 'recipientSources');
        self::assertSame([['Recipients' => false], []], $sources->invoke(null, null));
        self::assertSame(
            [
                ['Recipients 1' => false, 'Recipients 2' => '', 'Recipients 3' => '{{ field.value }}'],
                ['Recipient mapping 1' => false, 'Recipient mapping 2' => false],
            ],
            $sources->invoke(null, [
                'recipients' => [['name' => 'Missing address'], ['email' => ''], ['email' => '{{ field.value }}']],
                'recipientMapping' => [null, ['recipients' => 'invalid']],
            ]),
        );
    }

    public function testAnIsolatedTemplateDependencyRequiresManualReview(): void
    {
        $finding = TwigUsageScan::inspect("{% include 'example.twig' %}", 'content', 'isolated');

        self::assertSame('review', $finding['issue']);
        self::assertSame(1, $finding['line']);
    }

    public function testEditorReportsRepeatedRestrictionsOnEachAffectedLine(): void
    {
        $source = "Intro\n{{ max(1, 2) }}\n{{ form.name|upper }}\n{{ max(3, 4) }}\n{# {{ max(5, 6) }} #}\n{{ 'text'|raw }}";
        $findings = TwigUsageScan::inspectEditor($source, 'body', 'sandbox');

        self::assertSame([2, 4, 6], array_column($findings, 'line'));
        self::assertSame([
            'The `max` function is unavailable in restricted Twig.',
            'The `max` function is unavailable in restricted Twig.',
            'The `raw` filter is unavailable in restricted Twig.',
        ], array_column($findings, 'message'));
    }
}
