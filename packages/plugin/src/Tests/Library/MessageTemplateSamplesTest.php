<?php

namespace Solspace\Freeform\Tests\Library;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Notifications\Parsers\HtmlTemplateParser;
use Solspace\Freeform\Library\Codepack\MessageTemplateSamples;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Markup;

#[CoversClass(MessageTemplateSamples::class)]
class MessageTemplateSamplesTest extends TestCase
{
    public function testAllSamplesRenderWithTheirDocumentedVariables(): void
    {
        $twig = new Environment(new ArrayLoader(), ['strict_variables' => true]);
        $variables = [
            'form' => (object) ['name' => 'Contact'],
            'dateCreated' => new \DateTimeImmutable('2026-10-25 12:00:00'),
            'allFields' => [],
        ];

        foreach (['success', 'email'] as $type) {
            self::assertCount(4, MessageTemplateSamples::options($type));
            foreach (MessageTemplateSamples::options($type) as $id => $option) {
                $sample = MessageTemplateSamples::get($type, $id);
                self::assertSame($option['fileName'], $sample['fileName']);
                self::assertStringContainsString('<', $twig->createTemplate($sample['content'])->render($variables));
                if ('email' === $type) {
                    self::assertStringContainsString('{# subject:', $sample['content']);
                    self::assertStringContainsString('{# text #}', $sample['content']);
                    self::assertStringContainsString('__placeholderFromEmail__', $sample['content']);
                }
            }
        }

        self::assertNull(MessageTemplateSamples::get('email', '../default'));
    }

    public function testEditorRecognizesNewAndLegacyNotificationTokens(): void
    {
        $parser = new HtmlTemplateParser();
        foreach (['notification.fields.all', 'loops.fields.all'] as $token) {
            $source = '{{ '.$token.' }}';
            $parsed = $parser->fromTwig($source);
            self::assertStringContainsString('data-freeform-token="'.$token.'">All Fields</span>', $parsed);
            self::assertSame($source, $parser->toTwig($parsed));
        }
    }

    public function testFormSamplesSeparateMetadataAndUseEditorSafeFieldTokens(): void
    {
        $parser = new HtmlTemplateParser();
        $twig = new Environment(new ArrayLoader(), ['strict_variables' => true]);
        foreach (MessageTemplateSamples::options('email') as $id => $option) {
            $sample = MessageTemplateSamples::formEmail($id);
            self::assertSame($option['name'], $sample['name']);
            self::assertSame($option['fileName'], $sample['handle']);
            self::assertStringContainsString('{{ form.name }}', $sample['subject']);
            self::assertStringNotContainsString('{#', $sample['body']);
            self::assertStringNotContainsString('{%', $sample['body']);
            self::assertStringNotContainsString('__placeholder', json_encode($sample));
            self::assertSame($sample['body'], $parser->toTwig($parser->fromTwig($sample['body'])));
            $body = $twig->createTemplate($sample['body'])->render([
                'form' => (object) ['name' => 'Contact'],
                'dateCreated' => new \DateTimeImmutable('2026-11-03'),
                'notification' => ['fields' => ['all' => new Markup('<ul><li>Email: demo@example.test</li></ul>', 'UTF-8')]],
            ]);
            self::assertStringContainsString('<div', $body);
            if ('visitor-confirmation' !== $id) {
                self::assertStringContainsString('{{ notification.fields.all }}', $sample['body']);
                self::assertStringContainsString('Email: demo@example.test', $body);
            }
            self::assertSame(['name', 'handle', 'description', 'subject', 'body'], array_keys($sample));
        }
        self::assertNull(MessageTemplateSamples::formEmail('../team-notification'));
        self::assertNull(MessageTemplateSamples::formEmail('unknown'));
    }
}
