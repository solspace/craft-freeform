<?php

namespace Solspace\Freeform\Library\Security;

use Twig\Environment;
use Twig\Error\Error;
use Twig\Loader\ArrayLoader;
use Twig\Node\BodyNode;
use Twig\Node\Expression\Binary\ConcatBinary;
use Twig\Node\Expression\ConditionalExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Ternary\ConditionalTernary;
use Twig\Node\IfNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\Node\PrintNode;
use Twig\Node\SetNode;
use Twig\Node\TextNode;
use Twig\Node\WithNode;
use Twig\Source;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

final class ReturnUrlPolicy
{
    public const ALLOWED_ORIGINS = 'returnUrlAllowedOrigins';
    public const LEGACY_SOURCE = 'legacyReturnUrlSource';
    public const ADVANCED_TWIG = 'allowAdvancedReturnUrlTwig';

    private const UNKNOWN = "\0";
    private const MAX_BRANCHES = 32;
    private const MAX_APPROVAL_LENGTH = 2048;

    public static function legacySourceMatches(string $source, ?string $fingerprint): bool
    {
        return '' !== $source && null !== $fingerprint && hash('sha256', $source) === $fingerprint;
    }

    public static function validateDestination(?string $destination): ?string
    {
        if (null === $destination) {
            return null;
        }

        // Formatted Twig branches may add whitespace around the rendered URL.
        $destination = trim($destination, " \t\n\r");
        if ('' === $destination || preg_match('/[\x00-\x1f\x7f]/', $destination) || str_contains($destination, '\\')) {
            return null;
        }

        $origin = self::readOrigin($destination);
        if (null !== $origin) {
            [$normalized, $length] = $origin;

            return $normalized.substr($destination, $length);
        }

        // A colon in the first path segment denotes a scheme in the browser.
        return str_starts_with($destination, '//') || preg_match('~^[^/?#]*:~', $destination) ? null : $destination;
    }

    public static function validateRendered(string $destination, string $source, string $allowedOrigins, ?string $legacyFingerprint): ?string
    {
        $destination = self::validateDestination($destination);
        if (null === $destination || self::legacySourceMatches($source, $legacyFingerprint)) {
            return $destination;
        }

        $origin = self::readOrigin($destination)[0] ?? null;
        if (null === $origin) {
            return $destination;
        }

        $approved = self::parseAllowedOrigins($allowedOrigins) ?? [];
        $configured = self::analyze($source)['origins'];

        return \in_array($origin, $approved, true) || \in_array($origin, $configured, true) ? $destination : null;
    }

    /** @return ?list<string> */
    public static function parseAllowedOrigins(string $value): ?array
    {
        if (\strlen($value) > self::MAX_APPROVAL_LENGTH) {
            return null;
        }

        $origins = [];
        foreach (preg_split('/\r\n|\n|\r/', $value) as $line) {
            $line = trim($line, " \t");
            if ('' === $line) {
                continue;
            }

            $origin = self::readOrigin($line);
            if (null === $origin || !\in_array(substr($line, $origin[1]), ['', '/'], true)) {
                return null;
            }

            $origins[] = $origin[0];
        }

        return array_values(array_unique($origins));
    }

    /** @return array{origins: list<string>, dynamic: bool, invalid: bool} */
    public static function analyze(string $source): array
    {
        $origins = [];
        $dynamic = $invalid = false;
        foreach (self::possibleOutputs($source) as $output) {
            $prefix = trim(explode(self::UNKNOWN, $output, 2)[0], " \t\n\r");
            $hasUnknownOutput = str_contains($output, self::UNKNOWN);
            $origin = self::readOrigin($prefix);
            if (null !== $origin && (!$hasUnknownOutput || $origin[1] < \strlen($prefix))) {
                $origins[] = $origin[0];
            } elseif ($hasUnknownOutput && (null !== $origin || str_starts_with($prefix, '//')
                || preg_match('~^(?:https?:/|[^/?#]*$)~i', $prefix))) {
                $dynamic = true;
            }

            if (!$hasUnknownOutput && '' !== $prefix && null === self::validateDestination($prefix)) {
                $invalid = true;
            }
        }

        return ['origins' => array_values(array_unique($origins)), 'dynamic' => $dynamic, 'invalid' => $invalid];
    }

    /** @return ?array{string, int} */
    private static function readOrigin(string $url): ?array
    {
        if (!preg_match('~\A(?:(https?):)?//(\[[0-9a-f:.]+\]|[^:/?#\s]+)(?::([0-9]{1,5}))?(?=[/?#]|\z)~i', $url, $parts)) {
            return null;
        }

        $scheme = strtolower($parts[1]);
        $host = strtolower($parts[2]);
        if (str_starts_with($host, '[')) {
            if (!filter_var(substr($host, 1, -1), \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6)) {
                return null;
            }
        } else {
            if (preg_match('/[^\x00-\x7f]/', $host)) {
                $host = idn_to_ascii($host, \IDNA_DEFAULT, \INTL_IDNA_VARIANT_UTS46);
            }
            if (!$host || !filter_var($host, \FILTER_VALIDATE_DOMAIN, \FILTER_FLAG_HOSTNAME)) {
                return null;
            }
        }

        $port = isset($parts[3]) ? (int) $parts[3] : null;
        if (null !== $port && ($port < 1 || $port > 65535)) {
            return null;
        }
        if (('http' === $scheme && 80 === $port) || ('https' === $scheme && 443 === $port)) {
            $port = null;
        }

        return [('' === $scheme ? '' : $scheme.':').'//'.$host.(null === $port ? '' : ':'.$port), \strlen($parts[0])];
    }

    /** @return list<string> */
    private static function possibleOutputs(string $source): array
    {
        if (!preg_match('/\{[\{%#]/', $source)) {
            return [$source];
        }

        static $environment;
        if (null === $environment) {
            $environment = new Environment(new ArrayLoader(), ['autoescape' => false, 'optimizations' => 0]);
            // Analysis only parses Twig. It does not evaluate expressions or load templates.
            $environment->registerUndefinedFunctionCallback(static fn (string $name) => new TwigFunction($name));
            $environment->registerUndefinedFilterCallback(static fn (string $name) => new TwigFilter($name));
            $environment->registerUndefinedTestCallback(static fn (string $name) => new TwigTest($name));
        }

        try {
            $tree = $environment->parse($environment->tokenize(new Source($source, 'Return URL')));

            return self::outputs($tree->getNode('body'));
        } catch (Error|\OverflowException) {
            return [self::UNKNOWN];
        }
    }

    /** @return list<string> */
    private static function outputs(Node $node): array
    {
        if ($node instanceof TextNode) {
            return [$node->getAttribute('data')];
        }
        if ($node instanceof PrintNode) {
            return self::outputs($node->getNode('expr'));
        }
        if ($node instanceof ConstantExpression) {
            $value = $node->getAttribute('value');

            return [\is_scalar($value) ? (string) $value : ''];
        }
        if ($node instanceof ConditionalExpression || $node instanceof ConditionalTernary || $node instanceof IfNode) {
            if ($node instanceof ConditionalTernary) {
                $branches = [$node->getNode('left'), $node->getNode('right')];
                $outputs = [];
            } elseif ($node instanceof ConditionalExpression) {
                $branches = [$node->getNode('expr2'), $node->getNode('expr3')];
                $outputs = [];
            } else {
                $branches = array_values(iterator_to_array($node->getNode('tests')));
                $branches = array_filter($branches, static fn (int $index) => 1 === $index % 2, \ARRAY_FILTER_USE_KEY);
                $outputs = $node->hasNode('else') ? [] : [''];
                if ($node->hasNode('else')) {
                    $branches[] = $node->getNode('else');
                }
            }
            foreach ($branches as $branch) {
                $outputs = array_values(array_unique([...$outputs, ...self::outputs($branch)]));
                self::checkBranchCount($outputs);
            }

            return $outputs;
        }
        if ($node instanceof ConcatBinary) {
            return self::append(self::outputs($node->getNode('left')), self::outputs($node->getNode('right')));
        }
        if ($node instanceof WithNode) {
            return self::outputs($node->getNode('body'));
        }
        if ($node instanceof BodyNode || $node instanceof Nodes || Node::class === $node::class) {
            $outputs = [''];
            foreach ($node as $child) {
                $outputs = self::append($outputs, self::outputs($child));
            }

            return $outputs;
        }
        if ($node instanceof SetNode) {
            return [''];
        }

        return [self::UNKNOWN];
    }

    private static function append(array $prefixes, array $suffixes): array
    {
        $outputs = [];
        foreach ($prefixes as $prefix) {
            foreach ($suffixes as $suffix) {
                $output = explode(self::UNKNOWN, $prefix.$suffix, 2);
                $output = $output[0].(isset($output[1]) ? self::UNKNOWN : '');
                $outputs[$output] = $output;
                self::checkBranchCount($outputs);
            }
        }

        return array_values($outputs);
    }

    private static function checkBranchCount(array $branches): void
    {
        if (\count($branches) > self::MAX_BRANCHES) {
            throw new \OverflowException();
        }
    }
}
