<?php

namespace Solspace\Freeform\Tests\Library\Templates;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\CheckboxesField;
use Solspace\Freeform\Library\Templates\FormTemplateNodeVisitor;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Library\Templates\TemplateFieldValue;
use Twig\Error\LoaderError;
use Twig\Markup;
use Twig\Sandbox\SecurityError;

#[CoversClass(FormTemplateTwig::class)]
#[CoversClass(FormTemplateNodeVisitor::class)]
#[CoversClass(TemplateFieldValue::class)]
class FormTemplateTwigTest extends TestCase
{
    public function testCommonNotificationTokensRenderWithHtmlEscaping(): void
    {
        $field = $this->createStub(FieldInterface::class);
        $field->method('getLabel')->willReturn('Choice');
        $field->method('getValueAsString')->willReturn('<Example>');
        $field->method('getReadableOutputValue')->willReturn('First choice');
        $field->method('implements')->willReturn(true);
        $variables = [
            'allFields' => [$field],
            'submission' => ['dateCreated' => new \DateTime('2026-11-24 UTC')],
            'loops' => ['fields' => ['all' => new Markup('<p>Fields</p>', 'UTF-8')]],
        ];

        self::assertSame(
            'Nov 24 Choice: First choice / &lt;Example&gt; <p>Fields</p>',
            FormTemplateTwig::render(
                "{{ submission.dateCreated.format('M j') }} {% for field in allFields %}{{ field.label }}: {{ field.implements('options') ? field.labelsAsString : field.valueAsString }} / {{ field }}{% endfor %} {{ loops.fields.all }}",
                $variables,
                true,
            ),
        );
    }

    public function testContextOmitsObjectsAndKeepsScalarData(): void
    {
        self::assertSame('ok/literal', FormTemplateTwig::render(
            '{% if context.object is null and craft is not defined %}{{ context.text }}/{{ context.status }}{% endif %}',
            ['context' => ['object' => new \stdClass(), 'text' => 'ok', 'status' => 'literal']],
        ));
    }

    #[TestWith([null, ''])]
    #[TestWith([['newspaper'], 'Newspaper'])]
    public function testProjectsCheckboxLabelsWithOrWithoutSelections(?array $value, string $expected): void
    {
        $field = $this->getMockBuilder(CheckboxesField::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getOptions', 'getLabel'])
            ->getMock()
        ;
        $field->method('getOptions')->willReturn((new OptionCollection())->add('newspaper', 'Newspaper'));
        if (null !== $value) {
            $field->setValue($value);
        }

        self::assertSame($expected, FormTemplateTwig::render('{{ field.labelsAsString }}', ['field' => $field]));
    }

    public function testHtmlAndPlainTextCompileSeparately(): void
    {
        $source = '{{ text }}';
        $variables = ['text' => '<Example>'];

        self::assertSame('<Example>', FormTemplateTwig::render($source, $variables));
        self::assertSame('&lt;Example&gt;', FormTemplateTwig::render($source, $variables, true));
    }

    #[TestWith(["{{ constant('PHP_VERSION') }}"])]
    #[TestWith(["{{ ['name']|map(name => name|upper)|join }}"])]
    #[TestWith(["{% include 'form-example' %}"])]
    #[TestWith(['{% for item in 1..3 %}{{ item }}{% endfor %}'])]
    public function testRestrictedConstructsAreDenied(string $source): void
    {
        $this->expectException(SecurityError::class);

        FormTemplateTwig::render($source, []);
    }

    public function testExtendsAndBlockTagsAreAllowedForLayouts(): void
    {
        // Without a parent on the ArrayLoader this fails as a missing template, not a sandbox denial.
        $this->expectException(LoaderError::class);

        FormTemplateTwig::render(
            '{% extends "email-layout" %}{% block body %}Hello{% endblock %}',
            [],
        );
    }

    public function testExtendsResolvesApprovedSharedEmailLayouts(): void
    {
        $previousApp = \Craft::$app ?? null;
        $templates = sys_get_temp_dir().'/freeform-twig-'.uniqid('', true);
        mkdir($templates.'/_shared/emails', 0777, true);
        mkdir($templates.'/other', 0777, true);
        file_put_contents(
            $templates.'/_shared/emails/layout.twig',
            'Prefix {% block body %}{% endblock %} Suffix',
        );
        file_put_contents(
            $templates.'/other/layout.twig',
            'Other {% block body %}{% endblock %}',
        );

        \Craft::$app = new class($templates) {
            public function __construct(private string $templates) {}

            public function getConfig(): self
            {
                return $this;
            }

            public function getConfigFromFile(string $file): array
            {
                return [];
            }

            public function getPath(): self
            {
                return $this;
            }

            public function getSiteTemplatesPath(): string
            {
                return $this->templates;
            }
        };

        FormTemplateTwig::resetEnvironments();

        try {
            self::assertSame(
                'Prefix Hello Suffix',
                FormTemplateTwig::render(
                    '{% extends "_shared/emails/layout" %}{% block body %}Hello{% endblock %}',
                    [],
                ),
            );

            $this->expectException(LoaderError::class);
            FormTemplateTwig::render(
                '{% extends "other/layout" %}{% block body %}Hello{% endblock %}',
                [],
            );
        } finally {
            FormTemplateTwig::resetEnvironments();
            \Craft::$app = $previousApp;
            @unlink($templates.'/_shared/emails/layout.twig');
            @unlink($templates.'/other/layout.twig');
            @rmdir($templates.'/_shared/emails');
            @rmdir($templates.'/_shared');
            @rmdir($templates.'/other');
            @rmdir($templates);
        }
    }

    public function testExtendsAllowsConfiguredTemplateRoots(): void
    {
        $previousApp = \Craft::$app ?? null;
        $templates = sys_get_temp_dir().'/freeform-twig-'.uniqid('', true);
        mkdir($templates.'/emails', 0777, true);
        file_put_contents(
            $templates.'/emails/layout.twig',
            'Configured {% block body %}{% endblock %}',
        );

        \Craft::$app = new class($templates) {
            public function __construct(private string $templates) {}

            public function getConfig(): self
            {
                return $this;
            }

            public function getConfigFromFile(string $file): array
            {
                return [
                    'notificationTemplates' => [
                        'layoutDirectories' => ['emails'],
                    ],
                ];
            }

            public function getPath(): self
            {
                return $this;
            }

            public function getSiteTemplatesPath(): string
            {
                return $this->templates;
            }
        };

        FormTemplateTwig::resetEnvironments();

        try {
            self::assertSame(
                'Configured Hello',
                FormTemplateTwig::render(
                    '{% extends "emails/layout" %}{% block body %}Hello{% endblock %}',
                    [],
                ),
            );
        } finally {
            FormTemplateTwig::resetEnvironments();
            \Craft::$app = $previousApp;
            @unlink($templates.'/emails/layout.twig');
            @rmdir($templates.'/emails');
            @rmdir($templates);
        }
    }

    public function testAllowedTemplateNameMatchesRootsAndExactLayouts(): void
    {
        self::assertTrue(FormTemplateTwig::isAllowedTemplateName('_shared/emails/layout', ['_shared/emails']));
        self::assertTrue(FormTemplateTwig::isAllowedTemplateName('_shared/emails/layout.twig', ['_shared/emails']));
        self::assertTrue(FormTemplateTwig::isAllowedTemplateName('emails/brand', ['emails']));
        self::assertFalse(FormTemplateTwig::isAllowedTemplateName('pages/home', ['_shared/emails']));
    }
}
