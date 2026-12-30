<?php

namespace Solspace\Freeform\Tests\Integrations\Webhooks;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Twig\Sandbox\SecurityError;

#[CoversClass(Slack::class)]
class SlackTest extends TestCase
{
    public function testRestrictedMessageKeepsOrdinarySubmissionVariables(): void
    {
        $form = $this->createStub(Form::class);
        $form->method('getName')->willReturn('Contact us');
        $field = $this->createStub(FieldInterface::class);
        $field->method('getHandle')->willReturn('message');
        $field->method('getValueAsString')->willReturn('Hello');
        $submission = $this->createStub(Submission::class);
        $submission->id = 42;
        $submission->title = 'Received';
        $submission->method('getFieldCollection')->willReturn(new FieldCollection([$field]));
        $form->method('getSubmission')->willReturn($submission);

        $slack = $this->makeIntegration('{{ form.name }} #{{ submission.id }}: {{ submission.message.valueAsString }}');

        self::assertSame('Contact us #42: Hello', $slack->renderMessage($form));
    }

    public function testNewIntegrationsRequireOptInToUseTemplateIncludes(): void
    {
        $slack = $this->makeIntegration("{% include 'slack-message-footer' %}");

        $this->expectException(SecurityError::class);
        $slack->onBeforeSave();
    }

    public function testAdvancedModeUsesTheCraftRendererWithTheOriginalContext(): void
    {
        $slack = $this->makeIntegration('{{ form.name }}');
        $slack->setAdvancedTwigEnabled(true);
        $form = $this->createStub(Form::class);
        $previousApp = \Craft::$app;
        \Craft::$app = (object) ['view' => new class($form) {
            public function __construct(private Form $form) {}

            public function renderString(string $source, array $variables): string
            {
                TestCase::assertSame('{{ form.name }}', $source);
                TestCase::assertSame(['form' => $this->form, 'submission' => null], $variables);

                return 'Rendered by Craft';
            }
        }];

        try {
            self::assertSame('Rendered by Craft', $slack->renderMessage($form));
        } finally {
            \Craft::$app = $previousApp;
        }
    }

    private function makeIntegration(string $message): Slack
    {
        $slack = new Slack(null, null, null, null, true, false, 'test', 'Test Slack', new Type('Slack', Type::TYPE_WEBHOOKS), new NullLogger());
        (new \ReflectionProperty(Slack::class, 'message'))->setValue($slack, $message);

        return $slack;
    }
}
