<?php

namespace Solspace\Freeform\Library\Templates;

use Solspace\Freeform\Attributes\Property\Implementations\Options\Option;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Markup;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Node;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedMethodError;
use Twig\Sandbox\SecurityNotAllowedPropertyError;
use Twig\Sandbox\SecurityNotAllowedTagError;
use Twig\Sandbox\SecurityNotAllowedTestError;
use Twig\Sandbox\SecurityPolicy;

final class FormTemplateTwig
{
    public const FORM_PROPERTIES = ['id', 'name', 'handle', 'color', 'description', 'type'];
    public const FIELD_PROPERTIES = ['id', 'handle', 'label', 'type', 'value', 'valueAsString', 'labelsAsString'];
    public const FIELD_METHODS = ['__tostring', 'implements'];

    private const TESTS = ['defined', 'divisible by', 'empty', 'even', 'iterable', 'mapping', 'none', 'null', 'odd', 'same as', 'sequence', 'true'];

    public static function render(string $source, array $variables, bool $escapeHtml = false, bool $strictVariables = false): string
    {
        $name = $escapeHtml ? '__string_template__freeform_html' : '__string_template__freeform_text';

        return self::environment($escapeHtml, $strictVariables)->createTemplate($source, $name)->render(self::prepareContext($variables));
    }

    public static function validate(string $source): void
    {
        $template = self::environment(false)->createTemplate($source, '__string_template__freeform_text');
        $template->unwrap()->checkSecurity();
    }

    public static function prepareContext(array $variables): array
    {
        return array_map([self::class, 'project'], $variables);
    }

    public static function formatError(Error $error): string
    {
        return match (true) {
            $error instanceof SecurityNotAllowedTagError => strtr(Freeform::t('Tag "{name}" is not allowed.'), ['{name}' => $error->getTagName()]),
            $error instanceof SecurityNotAllowedFilterError => strtr(Freeform::t('Filter "{name}" is not allowed.'), ['{name}' => $error->getFilterName()]),
            $error instanceof SecurityNotAllowedFunctionError => strtr(Freeform::t('Function "{name}" is not allowed.'), ['{name}' => $error->getFunctionName()]),
            $error instanceof SecurityNotAllowedTestError => strtr(Freeform::t('Test "{name}" is not allowed.'), ['{name}' => $error->getTestName()]),
            $error instanceof SecurityNotAllowedMethodError => strtr(Freeform::t('Calling "{name}" method on a "{class}" object is not allowed.'), [
                '{name}' => $error->getMethodName(),
                '{class}' => $error->getClassName(),
            ]),
            $error instanceof SecurityNotAllowedPropertyError => strtr(Freeform::t('Calling "{name}" property on a "{class}" object is not allowed.'), [
                '{name}' => $error->getPropertyName(),
                '{class}' => $error->getClassName(),
            ]),
            default => $error->getRawMessage(),
        };
    }

    public static function getNodeViolation(Node $node): ?string
    {
        static $policy;
        static $visitor;
        $policy ??= self::createSecurityPolicy();
        $visitor ??= new FormTemplateNodeVisitor(self::TESTS);

        $tag = $node->getNodeTag();
        $filter = $node instanceof FilterExpression ? $node->getAttribute('name') : null;
        $function = $node instanceof FunctionExpression ? $node->getAttribute('name') : null;
        if ($node->hasAttribute('sandboxed_function_name')) {
            $function = $node->getAttribute('sandboxed_function_name');
        }

        try {
            $policy->checkSecurity($tag ? [$tag] : [], $filter ? [$filter] : [], $function ? [$function] : [], []);
        } catch (SecurityError $error) {
            return self::formatError($error);
        }

        return $visitor->getViolation($node);
    }

    private static function environment(bool $escapeHtml, bool $strictVariables = false): Environment
    {
        static $environments = [];

        if (!isset($environments[$escapeHtml][$strictVariables])) {
            $environment = new Environment(new ArrayLoader(), ['autoescape' => $escapeHtml ? 'html' : false, 'strict_variables' => $strictVariables]);
            $environment->addExtension(new SandboxExtension(self::createSecurityPolicy(), true));
            $environment->addNodeVisitor(new FormTemplateNodeVisitor(self::TESTS));
            $environments[$escapeHtml][$strictVariables] = $environment;
        }

        return $environments[$escapeHtml][$strictVariables];
    }

    private static function createSecurityPolicy(): SecurityPolicy
    {
        $policy = new SecurityPolicy(
            ['apply', 'for', 'if', 'set', 'with'],
            ['abs', 'capitalize', 'date', 'default', 'e', 'escape', 'first', 'join', 'keys', 'last', 'length', 'lower', 'nl2br', 'number_format', 'replace', 'round', 'slice', 'striptags', 'title', 'trim', 'upper', 'url_encode'],
            [
                \DateTimeImmutable::class => ['format'],
                TemplateFieldValue::class => self::FIELD_METHODS,
                TemplateFormValue::class => ['__tostring'],
            ],
            [
                TemplateFieldValue::class => self::FIELD_PROPERTIES,
                TemplateFormValue::class => self::FORM_PROPERTIES,
            ],
            [],
        );
        if (method_exists($policy, 'setStrict')) {
            $policy->setStrict(true);
            $policy->setAllowedTests(self::TESTS);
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
