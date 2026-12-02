<?php

namespace Solspace\Freeform\Library\Templates;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\Loader\LoaderInterface;
use Twig\Markup;
use Twig\Sandbox\SecurityPolicy;

final class FormTemplateTwig
{
    private const TESTS = ['defined', 'divisible by', 'empty', 'even', 'iterable', 'mapping', 'none', 'null', 'odd', 'same as', 'sequence', 'true'];

    /** Tags always available in notification sandboxes (includes documented layout tags). */
    private const DEFAULT_TAGS = ['apply', 'block', 'extends', 'for', 'if', 'set', 'with'];

    private const DEFAULT_FILTERS = ['abs', 'capitalize', 'date', 'default', 'e', 'escape', 'first', 'join', 'keys', 'last', 'length', 'lower', 'nl2br', 'number_format', 'replace', 'round', 'slice', 'striptags', 'title', 'trim', 'upper', 'url_encode'];

    /** @var array<string, Environment> */
    private static array $environments = [];

    public static function render(string $source, array $variables, bool $escapeHtml = false): string
    {
        $name = $escapeHtml ? '__string_template__freeform_html' : '__string_template__freeform_text';

        return self::environment($escapeHtml)->createTemplate($source, $name)->render(self::prepareContext($variables));
    }

    public static function prepareContext(array $variables): array
    {
        return array_map([self::class, 'project'], $variables);
    }

    /** @internal for tests */
    public static function resetEnvironments(): void
    {
        self::$environments = [];
    }

    /** @param list<string> $allowedRoots @internal for loader + tests */
    public static function isAllowedTemplateName(string $name, array $allowedRoots): bool
    {
        $normalized = str_replace('\\', '/', ltrim($name, '/'));
        $normalized = (string) preg_replace('/\.(twig|html)$/i', '', $normalized);

        foreach ($allowedRoots as $root) {
            $root = trim(str_replace('\\', '/', (string) $root), '/');
            if ('' === $root) {
                continue;
            }

            if ($normalized === $root || str_starts_with($normalized, $root.'/')) {
                return true;
            }
        }

        return false;
    }

    private static function environment(bool $escapeHtml): Environment
    {
        $config = self::sandboxConfig();
        $cacheKey = ($escapeHtml ? '1' : '0').':'.md5(serialize($config));

        if (!isset(self::$environments[$cacheKey])) {
            $environment = new Environment(self::loader($config), ['autoescape' => $escapeHtml ? 'html' : false]);
            $policy = new SecurityPolicy(
                $config['allowedTags'],
                $config['allowedFilters'],
                [
                    \DateTimeImmutable::class => ['format'],
                    TemplateFieldValue::class => ['__tostring', 'implements'],
                    TemplateFormValue::class => ['__tostring'],
                ],
                [
                    TemplateFieldValue::class => ['id', 'handle', 'label', 'type', 'value', 'valueAsString', 'labelsAsString'],
                    TemplateFormValue::class => ['id', 'name', 'handle', 'color', 'description', 'type'],
                ],
                $config['allowedFunctions'],
            );
            if (method_exists($policy, 'setStrict')) {
                $policy->setStrict(true);
                $policy->setAllowedTests(self::TESTS);
            }

            $environment->addExtension(new SandboxExtension($policy, true));
            $environment->addNodeVisitor(new FormTemplateNodeVisitor(self::TESTS));
            self::$environments[$cacheKey] = $environment;
        }

        return self::$environments[$cacheKey];
    }

    /**
     * @return array{
     *     allowedTags: list<string>,
     *     allowedFilters: list<string>,
     *     allowedFunctions: list<string>,
     *     templateRoots: list<string>
     * }
     */
    private static function sandboxConfig(): array
    {
        $sections = self::notificationSandboxSections();
        $tags = self::DEFAULT_TAGS;
        $filters = self::DEFAULT_FILTERS;
        $functions = [];
        $roots = [];

        foreach ($sections as $section) {
            $tags = [...$tags, ...self::stringList($section['allowedTags'] ?? [])];
            $filters = [...$filters, ...self::stringList($section['allowedFilters'] ?? [])];
            $functions = [...$functions, ...self::stringList($section['allowedFunctions'] ?? [])];
            // Legacy escape hatch; prefer notificationTemplates.layoutDirectories.
            $roots = [...$roots, ...self::stringList($section['templateRoots'] ?? [])];
        }

        $configuration = new NotificationTemplateConfiguration();

        return [
            'allowedTags' => array_values(array_unique($tags)),
            'allowedFilters' => array_values(array_unique($filters)),
            'allowedFunctions' => array_values(array_unique($functions)),
            'templateRoots' => array_values(array_unique([
                ...$configuration->getLayoutDirectories(),
                ...$configuration->getRegisteredLayoutNames(),
                ...$roots,
            ])),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function notificationSandboxSections(): array
    {
        $file = [];
        if (\class_exists(\Craft::class) && isset(\Craft::$app) && \is_object(\Craft::$app)) {
            try {
                $loaded = \Craft::$app->getConfig()->getConfigFromFile('freeform');
                if (\is_array($loaded) && isset($loaded['notificationSandbox']) && \is_array($loaded['notificationSandbox'])) {
                    $file = $loaded['notificationSandbox'];
                }
            } catch (\Throwable) {
                return [];
            }
        }

        if (!$file) {
            return [];
        }

        // Flat: notificationSandbox.allowedTags / templateRoots
        // Or nested: notificationSandbox.file / notificationSandbox.database
        $sections = [];
        foreach (['database', 'file'] as $source) {
            if (isset($file[$source]) && \is_array($file[$source])) {
                $sections[] = $file[$source];
            }
        }

        if ($sections) {
            return $sections;
        }

        return [$file];
    }

    /** @return list<string> */
    private static function stringList(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, static fn ($item) => \is_string($item) && '' !== $item));
    }

    private static function loader(array $config): LoaderInterface
    {
        $loaders = [new ArrayLoader()];
        $allowedRoots = $config['templateRoots'];

        if (\class_exists(\Craft::class) && isset(\Craft::$app) && \is_object(\Craft::$app)) {
            try {
                $siteTemplates = \Craft::$app->getPath()->getSiteTemplatesPath();
                if (is_dir($siteTemplates)) {
                    // Keep site templates as the root so `{% extends "_shared/emails/layout" %}`
                    // paths stay valid, but only serve templates under approved prefixes.
                    $loaders[] = new class($siteTemplates, $allowedRoots) extends FilesystemLoader {
                        /** @param list<string> $allowedRoots */
                        public function __construct(string $path, private array $allowedRoots)
                        {
                            parent::__construct($path);
                        }

                        protected function findTemplate(string $name, bool $throw = true): ?string
                        {
                            if (!FormTemplateTwig::isAllowedTemplateName($name, $this->allowedRoots)) {
                                if ($throw) {
                                    throw new LoaderError(\sprintf(
                                        'Template "%s" is outside the approved notification layout roots.',
                                        $name,
                                    ));
                                }

                                return null;
                            }

                            $path = parent::findTemplate($name, false);
                            if (null !== $path) {
                                return $path;
                            }

                            if (!str_ends_with($name, '.twig') && !str_ends_with($name, '.html')) {
                                $path = parent::findTemplate($name.'.twig', false);
                                if (null !== $path) {
                                    return $path;
                                }
                            }

                            return parent::findTemplate($name, $throw);
                        }
                    };
                }

                $emailDirectory = Freeform::getInstance()?->settings?->getSettingsModel()?->getAbsoluteEmailTemplateDirectory();
                if ($emailDirectory && is_dir($emailDirectory)) {
                    // File-based notification directory is already email-scoped.
                    $loaders[] = new class($emailDirectory) extends FilesystemLoader {
                        protected function findTemplate(string $name, bool $throw = true): ?string
                        {
                            $path = parent::findTemplate($name, false);
                            if (null !== $path) {
                                return $path;
                            }

                            if (!str_ends_with($name, '.twig') && !str_ends_with($name, '.html')) {
                                $path = parent::findTemplate($name.'.twig', false);
                                if (null !== $path) {
                                    return $path;
                                }
                            }

                            return parent::findTemplate($name, $throw);
                        }
                    };
                }
            } catch (\Throwable) {
                // Unit tests and early boot may not have a full Craft app.
            }
        }

        return 1 === \count($loaders) ? $loaders[0] : new ChainLoader($loaders);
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
            $value instanceof PaymentRecord => self::prepareContext($value->getAttributes([
                'id', 'integrationId', 'fieldId', 'submissionId', 'resourceId', 'type', 'amount', 'currency', 'status', 'link',
            ])),
            $value instanceof TemplateFieldValue, $value instanceof TemplateFormValue => $value,
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value),
            $value instanceof Markup => new Markup((string) $value, 'UTF-8'),
            \is_scalar($value) => $value,
            default => null,
        };
    }
}
