<?php

namespace Solspace\Freeform\Tests\Library\Templates;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Notifications\Parsers\HtmlTemplateParser;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsPostedContentProvider;
use Solspace\Freeform\Library\Templates\TwigDiagnostics;

#[CoversClass(TwigDiagnostics::class)]
class TwigDiagnosticsTest extends TestCase
{
    #[DataProvider('examples')]
    public function testChecksRestrictedTwig(string $context, string $source, array $lines): void
    {
        self::assertSame($lines, array_column(TwigDiagnostics::inspect($source, $context), 'line'));
    }

    public static function examples(): iterable
    {
        yield 'normal template' => ['sandbox', '{% for field in allFields %}{{ field.label|e }}{% endfor %} {{ form.name }}', []];

        yield 'restricted Craft global and form property' => ['sandbox', "<p>QA</p>\n{{ craft.entries() }}\n{{ form.layout }}", [2, 3]];

        yield 'include' => ['sandbox', "<p>QA</p>\n{% include 'header' %}", [2]];

        yield 'repeated tags and different blocked operations' => ['sandbox', "{% include 'header' %}\n{{ form.name|raw }}\n{# {% include 'body' %} #}\n{% include 'footer' %}\n{{ max(1, 2) }}", [1, 2, 4, 5]];

        yield 'unavailable function' => ['sandbox', "<p>QA</p>\n{{ siteUrl('contact') }}", [2]];

        yield 'HTML block keeps core Twig' => ['isolated', "{% include 'header' %}\n{{ form.layout }}", []];

        yield 'HTML block missing Craft global' => ['isolated', '{{ currentSite.name }}', [1]];

        yield 'local name' => ['sandbox', '{% set currentSite = "Example" %}{{ currentSite }}', []];

        yield 'literal brackets' => ['sandbox', '{# {{ craft.entries() }} #} {{ "craft.entries()" }}', []];

        yield 'upload user and form' => ['upload', '{{ currentUser.id }}/{{ form.handle }}', []];

        yield 'standard Save & Continue redirect' => ['resume', '/resume/{form.handle}?session-token={token}&key={{ key }}', []];

        yield 'nonstandard Save & Continue redirect' => ['resume', '/resume/{{ form.handle|upper }}?session-token={token}&key={{ key }}', [1]];

        yield 'Craft sender default' => ['fromEmail', '{{ craft.app.projectConfig.get("email.fromEmail") }}', []];

        yield 'sender name with literal prefix and suffix' => ['fromName', 'QA · {{ general.systemName }} Test', []];

        yield 'sender name with another Twig expression' => ['fromName', '{{ general.systemName }} {{ form.name }}', [1]];

        yield 'sender name inside a Twig comment' => ['fromName', '{# {{ general.systemName }} #}', []];

        yield 'email address with suffix stays restricted' => ['fromEmail', '{{ general.systemEmail }} Test', [1]];

        yield 'Return URL uses a fixed host' => ['return-url-origins', 'https://events.example/thanks', []];

        yield 'Return URL uses Twig after the host' => ['return-url-origins', 'https://events.example/thanks/{{ form.handle }}?id={{ submission.id }}', []];

        yield 'Return URL chooses between fixed destinations' => ['return-url-origins', '{{ confirmed ? "https://events.example/thanks" : "/thank-you" }}', []];

        yield 'Return URL uses Twig in the host' => ['return-url-origins', 'https://{{ form.handle }}.example/thanks', [1]];

        yield 'Return URL uses a Twig function for the full URL' => ['return-url-origins', '{{ siteUrl("thank-you") }}', [1]];
    }

    public function testNotificationContentKeepsFormattingWhenDiagnosticsReadEditorTokens(): void
    {
        $provider = new NotificationsPostedContentProvider(new HtmlTemplateParser());
        $editorToken = '<span contenteditable="false" data-freeform-token="max(1, 2)">Example</span>';
        $body = '<p style="color:#123456"><strong>Hello</strong> '.$editorToken.'</p>';
        $source = $provider->convertField('body', $body);

        self::assertSame('<p style="color:#123456"><strong>Hello</strong> {{ max(1, 2) }}</p>', $source);
        self::assertSame(['blocked'], array_column(TwigDiagnostics::analyze($source, 'sandbox'), 'kind'));
        self::assertSame('Hello {{ max(1, 2) }}', $provider->convertField('subject', $body));

        $sender = $provider->convertField('fromEmail', '<span data-freeform-token="general.systemEmail">System Email</span>');
        self::assertSame([], TwigDiagnostics::inspect($sender, 'fromEmail'));
    }

    #[DataProvider('scanExamples')]
    public function testScanDistinguishesConflictsFromManualReview(string $context, string $source, array $kinds): void
    {
        self::assertSame($kinds, array_column(TwigDiagnostics::analyze($source, $context, checkDependencies: true), 'kind'));
    }

    public static function scanExamples(): iterable
    {
        yield 'Craft function' => ['sandbox', '{{ siteUrl("contact") }}', ['blocked']];

        yield 'invalid syntax' => ['sandbox', '{% if form.name %}', ['review']];

        yield 'invalid closing tag' => ['sandbox', '{% for field in allFields %}{% endif %}', ['review']];

        yield 'file reference in isolated mode' => ['isolated', '{% include "header" %}', ['review']];

        yield 'base template in isolated mode' => ['isolated', '{% extends "layout" %}', ['review']];

        yield 'default notification data' => ['sandbox', '{% for field in allFields %}{{ field.valueAsString }}{% endfor %}', []];

        yield 'notification general variables' => [TwigDiagnostics::NOTIFICATION, '{{ general.time12 }} {{ general.time24 }} {{ general.dateLong }} {{ general.siteName }} {{ general.systemName }}', []];

        yield 'notification general variables do not make Craft globals available' => [TwigDiagnostics::NOTIFICATION, '{{ general.siteName }} {{ currentSite.name }}', ['blocked']];

        yield 'notification general variables are unavailable to scheduled exports' => ['export', '{{ general.time12 }}', ['blocked']];

        yield 'blocked field method' => ['sandbox', '{% for field in allFields %}{{ field.getValue() }}{% endfor %}', ['blocked']];

        yield 'only the user ID is available for uploads' => ['upload', '{{ currentUser.username }}', ['blocked']];

        yield 'ordinary resume placeholders' => ['resume', '/resume?t={token}&k={key}', []];
    }

    #[DataProvider('layoutExamples')]
    public function testScanIdentifiesLayoutReferences(string $source, bool $layout): void
    {
        $references = array_filter(TwigDiagnostics::analyze($source, 'sandbox', checkDependencies: true), static fn (array $warning): bool => $warning['layout'] ?? false);

        self::assertSame($layout, (bool) $references);
    }

    public static function layoutExamples(): iterable
    {
        yield 'include tag' => ["{% include 'email/footer.twig' %}", true];

        yield 'include function' => ["{{ include('email/footer.twig') }}", true];

        yield 'extends' => ["{# Email layout #}\n{% extends 'email/layout.twig' %}{% block body %}Hello{% endblock %}", true];

        yield 'embed' => ["{% embed 'email/layout.twig' %}{% block body %}Hello{% endblock %}{% endembed %}", true];

        yield 'comment' => ["{# {% include 'email/footer.twig' %} #}", false];

        yield 'another advanced function' => ['{{ siteUrl("contact") }}', false];
    }
}
