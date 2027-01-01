<?php

namespace Solspace\Freeform\Library\Templates;

use Solspace\Freeform\Attributes\Property\Implementations\Options\Option;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Markup;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Node;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedTagError;
use Twig\Sandbox\SecurityPolicy;

final class FormTemplateTwig
{
    private const TESTS = ['defined', 'divisible by', 'empty', 'even', 'iterable', 'mapping', 'none', 'null', 'odd', 'same as', 'sequence', 'true'];
    private const TAGS = ['apply', 'for', 'if', 'set', 'with'];
    private const FILTERS = ['abs', 'capitalize', 'date', 'default', 'e', 'escape', 'first', 'join', 'keys', 'last', 'length', 'lower', 'nl2br', 'number_format', 'replace', 'round', 'slice', 'striptags', 'title', 'trim', 'upper', 'url_encode'];

    public static function render(string $source, array $variables, bool $escapeHtml = false, bool $strictVariables = false): string
    {
        $name = $escapeHtml ? '__string_template__freeform_html' : '__string_template__freeform_text';

        return self::environment($escapeHtml, $strictVariables)->createTemplate($source, $name)->render(self::prepareContext($variables));
    }

    public static function prepareContext(array $variables): array
    {
        return array_map([self::class, 'project'], $variables);
    }

    public static function validate(string $source): void
    {
        $environment = self::environment(false);
        $template = $environment->createTemplate($source, '__string_template__freeform_text');
        $template->unwrap($environment)->checkSecurity();
    }

    public static function validationMessage(TwigError $error, bool $multiline): string
    {
        $message = self::restrictionMessage($error) ?? self::syntaxMessage($error->getRawMessage());
        $line = $error->getTemplateLine();

        return $multiline && $line > 0
            ? Freeform::t('Line {line}: {message}', ['line' => $line, 'message' => $message])
            : $message;
    }

    public static function restrictionMessage(TwigError $error): ?string
    {
        return match (true) {
            $error instanceof SecurityNotAllowedFunctionError => Freeform::t('The `{function}` function is unavailable in restricted Twig.', ['function' => $error->getFunctionName()]),
            $error instanceof SecurityNotAllowedFilterError => Freeform::t('The `{filter}` filter is unavailable in restricted Twig.', ['filter' => $error->getFilterName()]),
            $error instanceof SecurityNotAllowedTagError && \in_array($error->getTagName(), ['extends', 'include', 'embed', 'import', 'from', 'use'], true) => Freeform::t('This tag loads another template. It requires advanced Twig in this context.'),
            $error instanceof SecurityNotAllowedTagError => Freeform::t('The `{tag}` tag is unavailable in restricted Twig.', ['tag' => $error->getTagName()]),
            $error instanceof SecurityError => Freeform::t('This expression is unavailable in restricted Twig.'),
            default => null,
        };
    }

    public static function inspectNode(Node $node): ?string
    {
        static $visitor;
        $visitor ??= new FormTemplateNodeVisitor(self::TESTS);
        if ($error = $visitor->restriction($node)) {
            return self::restrictionMessage($error);
        }

        $tag = $node->getNodeTag();
        $filter = $node instanceof FilterExpression ? $node->getAttribute('name') : null;
        $function = $node instanceof FunctionExpression
            ? $node->getAttribute('name')
            : ($node->hasAttribute('sandboxed_function_name') ? $node->getAttribute('sandboxed_function_name') : null);

        try {
            self::securityPolicy()->checkSecurity($tag ? [$tag] : [], $filter ? [$filter] : [], $function ? [$function] : [], []);
        } catch (SecurityError $error) {
            return self::restrictionMessage($error);
        }

        return null;
    }

    public static function syntaxMessage(string $message): string
    {
        return match (true) {
            'Unclosed "variable".' === $message, str_contains($message, '("end of print statement" expected') => Freeform::t('Twig expected a closing }} for this expression.'),
            'Unclosed "block".' === $message, str_contains($message, '("end of statement block" expected') => Freeform::t('Twig expected a closing %} for this tag.'),
            'Unclosed comment.' === $message => Freeform::t('Twig expected a closing #} for this comment.'),
            str_starts_with($message, 'Unexpected end of template.') => Freeform::t('Twig reached the end of the template before this expression or block was complete.'),
            str_contains($message, 'Unexpected token "') => Freeform::t('Twig found an unexpected token. Check the expression or tag on this line.'),
            str_starts_with($message, 'Unexpected character "') => Freeform::t('Twig found an unexpected character. Check the expression on this line.'),
            str_starts_with($message, 'Unknown ') => Freeform::t('This expression is unavailable in restricted Twig.'),
            default => Freeform::t('Review the Twig syntax on this line.'),
        };
    }

    private static function environment(bool $escapeHtml, bool $strictVariables = false): Environment
    {
        static $environments = [];

        $key = ((int) $escapeHtml << 1) | (int) $strictVariables;
        if (!isset($environments[$key])) {
            $environment = new Environment(new ArrayLoader(), ['autoescape' => $escapeHtml ? 'html' : false, 'strict_variables' => $strictVariables]);
            $environment->addExtension(new SandboxExtension(self::securityPolicy(), true));
            $environment->addNodeVisitor(new FormTemplateNodeVisitor(self::TESTS));
            $environments[$key] = $environment;
        }

        return $environments[$key];
    }

    private static function securityPolicy(): SecurityPolicy
    {
        static $policy;
        if (!isset($policy)) {
            $policy = new SecurityPolicy(
                self::TAGS,
                self::FILTERS,
                [
                    \DateTimeImmutable::class => ['format'],
                    TemplateFieldValue::class => ['__tostring', 'implements'],
                    TemplateFormValue::class => ['__tostring'],
                ],
                [
                    TemplateFieldValue::class => ['id', 'handle', 'label', 'type', 'value', 'valueAsString', 'labelsAsString'],
                    TemplateFormValue::class => ['id', 'name', 'handle', 'color', 'description', 'type'],
                ],
                [],
            );
            if (method_exists($policy, 'setStrict')) {
                $policy->setStrict(true);
                $policy->setAllowedTests(self::TESTS);
            }
        }

        return $policy;
    }

    private static function project(mixed $value): mixed
    {
        return match (true) {
            \is_array($value) => self::prepareContext($value),
            $value instanceof Form => new TemplateFormValue($value),
            $value instanceof Submission => [
                'id' => $value->id,
                'incrementalId' => $value->incrementalId,
                'token' => $value->token,
                'title' => $value->title,
                'dateCreated' => self::project($value->dateCreated),
                'status' => $value->getStatus(),
                'cpEditUrl' => $value->getCpEditUrl(),
                'userId' => $value->userId,
                'ip' => $value->ip,
                'sourceUrl' => $value->sourceUrl,
            ],
            $value instanceof FieldInterface => new TemplateFieldValue($value, self::project($value->getValue())),
            $value instanceof Option => ['value' => $value->getValue(), 'label' => $value->getLabel(), 'color' => $value->getColor()],
            $value instanceof TemplateFieldValue, $value instanceof TemplateFormValue => $value,
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value),
            $value instanceof Markup => new Markup((string) $value, 'UTF-8'),
            \is_scalar($value) => $value,
            default => null,
        };
    }
}
