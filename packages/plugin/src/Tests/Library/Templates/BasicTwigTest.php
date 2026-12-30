<?php

namespace Solspace\Freeform\Tests\Library\Templates;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Library\Templates\TwigDiagnostics;

#[CoversClass(BasicTwig::class)]
class BasicTwigTest extends TestCase
{
    public function testBasicUpdatesUseRestrictedRenderingInAnAdvancedScope(): void
    {
        $source = 'Contact {{ form.name|upper }}';
        $saved = BasicTwig::prepare('Contact us', $source, false);
        self::assertTrue(BasicTwig::isBasic($saved));
        self::assertSame($source, BasicTwig::editorSource($saved));
        self::assertSame($saved, BasicTwig::prepare($saved, $source, false));
        self::assertSame($saved, BasicTwig::prepare($saved, $source, true));
        $next = BasicTwig::prepare($saved, '{{ form.name }}', false);
        self::assertTrue(BasicTwig::isBasic($next));

        $form = $this->createStub(Form::class);
        $form->method('allowsLegacyTwig')->willReturn(true);
        $form->method('getName')->willReturn('Sales');
        $legacy = $this->createMock(IsolatedTwig::class);
        $legacy->expects(self::never())->method('render');

        self::assertSame('Contact SALES', FormTwigScope::IntegrationMappings->render($form, $legacy, $saved, ['form' => $form]));
    }

    public function testUnsupportedTwigDoesNotPassBasicValidation(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Function "max" is not allowed');

        BasicTwig::prepareTree(5, '{{ max(1, 2) }}', false);
    }

    public function testPostingAnExistingAdvancedEditorValuePreservesOuterWhitespace(): void
    {
        $source = '{{ max(1, 2) }}';
        $stored = "\n".$source."\n\n";

        self::assertSame($stored, BasicTwig::prepare($stored, $source, false));
    }

    #[TestWith(['New submission on {{ form.name }}', 'Submission on {{ form.name|upper }}', 'sandbox'])]
    #[TestWith(['{{ general.systemName }} Test', '{{ general.systemName }} Support', 'fromName'])]
    #[TestWith(['{{ general.systemReplyToEmail }}', 'support@example.test', 'replyToEmail'])]
    #[TestWith(['{% for field in allFields %}{{ field.label }}{% endfor %}', '{{ form.name }}', 'sandbox'])]
    public function testCompatibleTemplateSourceIsEditableAndUsesRestrictedRenderingOnceChanged(string $saved, string $draft, string $context): void
    {
        self::assertFalse(BasicTwig::requiresAdvancedTemplateEditing($saved, $context));
        self::assertSame($saved, BasicTwig::prepare($saved, $saved, false, templateContext: $context));

        $updated = BasicTwig::prepare($saved, $draft, false, templateContext: $context);
        self::assertSame($draft, BasicTwig::editorSource($updated));
        self::assertSame(str_contains($draft, '{{'), BasicTwig::isBasic($updated));
    }

    #[TestWith(['{{ max(1, 2) }}', 'replyToEmail'])]
    #[TestWith(['{% include "shared" %}', 'sandbox'])]
    #[TestWith(['{{ craft.app.name }}', 'sandbox'])]
    #[TestWith(['$REPLY_TO', 'replyToEmail'])]
    public function testSavedAdvancedTemplateSourceSurvivesUnrelatedEditsAndCannotBeReplaced(string $source, string $context): void
    {
        self::assertTrue(BasicTwig::requiresAdvancedTemplateEditing($source, $context));
        self::assertSame($source, BasicTwig::prepare($source, $source, false, templateContext: $context));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(AdvancedTwig::EDIT_DENIED);
        BasicTwig::prepare($source, 'New wording '.$source, false, templateContext: $context);
    }

    public function testAnEditableReplyToCannotSaveDisallowedTwig(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Function "max" is not allowed');

        BasicTwig::prepare('support@example.test', '{{ max(1, 2) }}', false, templateContext: 'replyToEmail');
    }

    public function testSandboxErrorsIncludeAllDetectedIssues(): void
    {
        self::assertCount(2, BasicTwig::getSandboxErrors("{{ emailBody|raw }}\n{{ max(1, 2) }}"));
        self::assertSame([], BasicTwig::getSandboxErrors('<body>{{ emailBody }}</body>'));
    }

    public function testSingleLineFieldErrorsOmitTheLineNumber(): void
    {
        $errors = BasicTwig::getSandboxErrors('{{ max(1, 2) }}', 'replyToEmail', includeLineNumbers: false);

        self::assertCount(1, $errors);
        self::assertStringStartsWith('Unavailable in restricted Twig.', $errors[0]);
    }

    public function testRestrictedNotificationValidationRecognizesCraftSenderDefaults(): void
    {
        self::assertSame([], BasicTwig::getSandboxErrors('{{ craft.app.projectConfig.get("email.fromEmail") }}', 'fromEmail'));
        self::assertSame([], BasicTwig::getSandboxErrors('Support · {{ general.systemName }}', 'fromName'));
        self::assertCount(1, BasicTwig::getSandboxErrors('{{ general.systemEmail }}', 'sandbox'));
    }

    public function testRestrictedNotificationValidationAcceptsGeneralVariables(): void
    {
        $source = 'Submitted at {{ general.time12 }}';

        self::assertSame([], BasicTwig::getSandboxErrors($source, TwigDiagnostics::NOTIFICATION));
        self::assertSame($source, BasicTwig::editorSource(BasicTwig::prepare(null, $source, false, templateContext: TwigDiagnostics::NOTIFICATION)));
    }

    public function testAnEmptyStringIsPreservedForNewProperties(): void
    {
        self::assertSame('', BasicTwig::prepare(null, '', false));
    }

    public function testUnchangedLegacySourcesSurviveEditingASeparateNestedValue(): void
    {
        $legacy = '{{ max(1, 2) }}';
        $original = ['input' => ['title' => $legacy, 'aria-label' => 'Plain']];
        $modified = ['input' => ['title' => $legacy, 'aria-label' => '{{ form.name }}']];
        $result = BasicTwig::prepareTree($original, $modified, false);

        self::assertSame($legacy, $result['input']['title']);
        self::assertTrue(BasicTwig::isBasic($result['input']['aria-label']));
        self::assertSame($modified, BasicTwig::editorValues($result));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(AdvancedTwig::EDIT_DENIED);
        BasicTwig::prepareTree($result, ['input' => ['aria-label' => '{{ form.name }}']], false);
    }
}
