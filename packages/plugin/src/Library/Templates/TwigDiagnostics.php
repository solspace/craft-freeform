<?php

namespace Solspace\Freeform\Library\Templates;

use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingDestination;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Services\MailerService;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\AssignNameExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\NameExpression;
use Twig\Node\ForNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Source;
use Twig\Template;

final class TwigDiagnostics
{
    public const NOTIFICATION = 'notification';
    public const CONTEXTS = ['sandbox', 'export', 'upload', 'isolated', 'resume', 'fromEmail', 'fromName', 'replyToEmail', 'post-forwarding', 'return-url-origins'];
    public const EXPORT_PROFILE_PROPERTIES = ['id', 'name', 'formId', 'limit', 'dateRange'];

    /** @return list<array{line: int, message: string}> */
    public static function inspect(string $source, string $context): array
    {
        return array_map(static fn (array $warning): array => [
            'line' => $warning['line'],
            'message' => $warning['message'],
        ], self::analyze($source, $context));
    }

    /** @return list<array{line: int, message: string, kind: string, layout?: bool}> */
    public static function analyze(string $source, string $context, bool $checkDependencies = false): array
    {
        if ('return-url-origins' === $context) {
            $configuration = ReturnUrlPolicy::analyze($source);

            return $configuration['dynamic'] && !$configuration['invalid']
                ? [['line' => 1, 'kind' => 'review', 'message' => Freeform::t('Twig chooses the Return URL host.')]]
                : [];
        }

        if ('post-forwarding' === $context) {
            $error = (new PostForwardingDestination())->getConfigurationError($source);

            return $error ? [['line' => 1, 'kind' => 'blocked', 'message' => Freeform::t($error)]] : [];
        }

        if ('resume' === $context) {
            return SaveRedirectTwig::requiresAdvancedTwig($source)
                ? [['line' => 1, 'kind' => 'blocked', 'message' => Freeform::t('Requires advanced Twig. Restricted redirects support {token}, {key}, and {handle}.', [
                    'token' => '`{token}`',
                    'key' => '`{key}`',
                    'handle' => '`{form.handle}`',
                ])]]
                : [];
        }

        if (\in_array($context, ['fromEmail', 'fromName', 'replyToEmail'], true) && MailerService::usesCraftSenderDefault($context, $source)) {
            return [];
        }

        if (!preg_match('/\{[\{%#]/', $source)) {
            return [];
        }

        try {
            $environment = new Environment(new ArrayLoader(), ['optimizations' => 0]);
            $tree = $environment->parse($environment->tokenize(new Source($source, 'Freeform editor')));
        } catch (Error $error) {
            $detail = $error->getRawMessage();
            $blocked = (bool) preg_match('/^Unknown (?:"[^"]+" )?(?:function|filter|test|tag)\b/i', $detail);
            $message = $blocked
                ? Freeform::t('Unavailable in restricted Twig. {detail}', ['detail' => self::formatQuotedCode($detail)])
                : Freeform::t('Check Twig syntax. {detail}', ['detail' => self::formatQuotedCode($detail)]);

            return [['line' => max(1, $error->getTemplateLine()), 'kind' => $blocked ? 'blocked' : 'review', 'message' => $message]];
        }

        $nodes = iterator_to_array(self::nodes($tree), false);
        $assigned = [];
        $loopFields = [];
        foreach ($nodes as $node) {
            if ($node instanceof AssignNameExpression) {
                $name = $node->getAttribute('name');
                $assigned[$name] = ($assigned[$name] ?? 0) + 1;
            }
            if ($checkDependencies && $node instanceof ForNode) {
                $sequence = $node->getNode('seq');
                if ($sequence instanceof NameExpression && \in_array($sequence->getAttribute('name'), ['allFields', 'allFieldsAndBlocks'], true)) {
                    $loopFields[$node->getNode('value_target')->getAttribute('name')] = true;
                }
            }
        }

        $unavailableGlobals = ['craft', 'currentSite', 'primarySite', 'siteName', 'siteUrl', 'systemName', 'view', 'devMode', 'loginUrl', 'logoutUrl', 'now', 'today'];
        if (self::NOTIFICATION !== $context) {
            $unavailableGlobals[] = 'general';
        }
        if ('upload' !== $context) {
            $unavailableGlobals[] = 'currentUser';
        }

        $warnings = [];
        $dependencies = [];
        $layoutReferences = [];
        foreach ($nodes as $node) {
            $line = max(1, $node->getTemplateLine());
            if ('isolated' !== $context && null !== ($violation = FormTemplateTwig::getNodeViolation($node))) {
                $warnings[$line][$violation] = Freeform::t('Unavailable in restricted Twig. {detail}', ['detail' => self::formatQuotedCode($violation)]);
            }

            if ($node instanceof NameExpression) {
                $name = $node->getAttribute('name');
                if (!isset($assigned[$name]) && \in_array($name, $unavailableGlobals, true)) {
                    $warnings[$line][$name] = Freeform::t('Requires advanced Twig. The `{name}` variable is unavailable in this context.', ['name' => $name]);
                }
            } elseif ('isolated' !== $context && $node instanceof GetAttrExpression) {
                $object = $node->getNode('node');
                $attribute = $node->getNode('attribute');
                if ($object instanceof NameExpression && 'form' === $object->getAttribute('name') && !isset($assigned['form']) && $attribute instanceof ConstantExpression) {
                    $name = $attribute->getAttribute('value');
                    if (Template::METHOD_CALL === $node->getAttribute('type') || !\in_array($name, FormTemplateTwig::FORM_PROPERTIES, true)) {
                        $warnings[$line]['form.'.$name] = Freeform::t('Requires advanced Twig. `{name}` is unavailable in this context.', ['name' => 'form.'.$name]);
                    }
                }
                if ($object instanceof NameExpression && isset($loopFields[$object->getAttribute('name')])
                    && 1 === $assigned[$object->getAttribute('name')] && $attribute instanceof ConstantExpression) {
                    $name = $attribute->getAttribute('value');
                    $allowed = Template::METHOD_CALL === $node->getAttribute('type') ? FormTemplateTwig::FIELD_METHODS : FormTemplateTwig::FIELD_PROPERTIES;
                    if (!\in_array($name, $allowed, true)) {
                        $warnings[$line]['field.'.$name] = Freeform::t('Requires advanced Twig. The field attribute `{name}` is unavailable in restricted Twig.', ['name' => $name]);
                    }
                }
                if ($checkDependencies && 'upload' === $context && $object instanceof NameExpression
                    && 'currentUser' === $object->getAttribute('name') && !isset($assigned['currentUser'])
                    && $attribute instanceof ConstantExpression && 'id' !== $attribute->getAttribute('value')) {
                    $warnings[$line]['currentUser'] = Freeform::t('Restricted upload locations only provide `currentUser.id`.');
                }
                if ('export' === $context && $object instanceof NameExpression && $attribute instanceof ConstantExpression) {
                    $root = $object->getAttribute('name');
                    $properties = match ($root) {
                        'profile' => self::EXPORT_PROFILE_PROPERTIES,
                        'date' => ['toDateString'],
                        default => null,
                    };
                    $name = $attribute->getAttribute('value');
                    if (null !== $properties && !isset($assigned[$root])
                        && (Template::METHOD_CALL === $node->getAttribute('type') || !\in_array($name, $properties, true))) {
                        $reference = $root.'.'.$name;
                        $warnings[$line][$reference] = Freeform::t('Requires advanced Twig. `{name}` is unavailable in this context.', ['name' => $reference]);
                    }
                }
            }

            if ($checkDependencies) {
                $tag = $node->getNodeTag();
                $function = $node instanceof FunctionExpression ? $node->getAttribute('name') : null;
                $isLayout = \in_array($tag, ['include', 'embed', 'extends', 'use'], true) || 'include' === $function
                    || ($node instanceof ModuleNode && $node->hasNode('parent'));
                if ($isLayout) {
                    $layoutReferences[$line] = true;
                }
                if ('isolated' === $context && ($isLayout || \in_array($tag, ['import', 'from'], true) || \in_array($function, ['source', 'template_from_string'], true))) {
                    $dependencies[$line] = Freeform::t('Review this template reference. Isolated Twig and Craft Twig can load templates from different locations.');
                }
            }
        }

        $lines = array_unique(array_merge(array_keys($warnings), array_keys($dependencies)));
        sort($lines);
        $result = [];
        foreach ($lines as $line) {
            $result[] = isset($warnings[$line])
                ? ['line' => $line, 'kind' => 'blocked', 'message' => implode(' ', $warnings[$line])] + (isset($layoutReferences[$line]) ? ['layout' => true] : [])
                : ['line' => $line, 'kind' => 'review', 'message' => $dependencies[$line]];
        }

        if ($checkDependencies) {
            // Keep a confirmed incompatibility visible even when earlier lines need manual review.
            usort($result, static fn (array $left, array $right): int => strcmp($left['kind'], $right['kind']) ?: ($left['line'] <=> $right['line']));
        }

        return \array_slice($result, 0, 20);
    }

    private static function formatQuotedCode(string $message): string
    {
        return preg_replace('/"([^"`\r\n]+)"/', '`$1`', $message) ?? $message;
    }

    private static function nodes(Node $node): iterable
    {
        yield $node;
        foreach ($node as $child) {
            yield from self::nodes($child);
        }
    }
}
