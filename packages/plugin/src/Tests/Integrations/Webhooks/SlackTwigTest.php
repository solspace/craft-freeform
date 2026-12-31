<?php

namespace Solspace\Freeform\Tests\Integrations\Webhooks;

use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\Templates\BasicTwig;

/**
 * @coversNothing
 */
final class SlackTwigTest extends TestCase
{
    public function testBasicDraftStaysRestrictedWhenApprovalIsEnabled(): void
    {
        $source = 'Hello {{ form.name }}';
        $stored = Slack::prepareMessage($source, null, false, true);

        self::assertTrue(BasicTwig::isBasic($stored));
        self::assertSame($source, BasicTwig::editorSource($stored));
        self::assertSame($stored, Slack::prepareMessage($source, $stored, true, true));
    }

    public function testAdvancedTemplateIsPreservedOnUnchangedSave(): void
    {
        $stored = "Today\r\n{{ now }}";

        self::assertSame($stored, Slack::prepareMessage("Today\n{{ now }}", $stored, true, false));
    }

    public function testAuthorizedEditorCanChangeApprovedMessage(): void
    {
        $source = 'Today {{ now }}';

        self::assertSame($source, Slack::prepareMessage($source, null, true, true));
    }
}
