<?php

namespace Solspace\Freeform\Tests\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Database\DatabaseIntegrity;
use Solspace\Freeform\Library\Database\ForeignKeyRepair;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Services\DiagnosticsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;

#[CoversClass(DiagnosticsService::class)]
class DiagnosticsDatabaseTest extends TestCase
{
    use UsesCraft6Container;

    private mixed $previousApp;

    protected function setUp(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite is required.');
        }

        $this->previousApp = \Craft::$app;
        config(['database.connections.testing.prefix' => 'craft_']);
        DB::purge('testing');
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    public function testHealthyMetadataPassesWithoutSubmissionQueries(): void
    {
        $service = $this->fixture();
        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $items = $service->getDatabaseChecks();
        $item = $items[0];
        $this->assertSame([], $item->getWarnings());
        $this->assertStringContainsString('All expected keys present', (string) $item->getMarkup());
        $this->assertSame([], $items[1]->getWarnings());
        $this->assertStringContainsString('All expected tables, columns, and indexes present', (string) $items[1]->getMarkup());
        foreach ($queries as $sql) {
            if (!str_contains($sql, 'sqlite_master') && !str_contains($sql, 'pragma_')) {
                $this->assertStringNotContainsString('craft_freeform_submissions', $sql);
            }
        }
    }

    public function testMissingKeyRendersWarningAndConsoleInstructions(): void
    {
        $item = $this->fixture(true)->getDatabaseChecks()[0];
        $this->assertCount(1, $item->getWarnings());
        $this->assertStringContainsString('Requires attention', (string) $item->getMarkup());
        $message = (string) $item->getWarnings()[0]->getMessage();
        $this->assertStringContainsString('repair-foreign-keys --dry-run=1', $message);
        $this->assertStringContainsString('craft_freeform_submissions_contact_1', $message);
        $this->assertStringContainsString('1 expected database relationships', $message);
    }

    public function testDatabaseWarningTranslatesSentencesAndCountParameters(): void
    {
        $item = $this->fixture(true, [
            '{count} expected database relationships require attention. Missing or incorrect foreign keys can prevent related submission data from being deleted.' => '{count} relations nécessitent une intervention.',
            'The key is missing. Run the console utility to check for orphaned rows before restoring it.' => 'La clé est manquante.',
            'This check examines database structure only; use the submission scan below or the console utility to check orphaned rows.' => 'Cette vérification examine uniquement la structure.',
        ])->getDatabaseChecks()[0];

        $message = (string) $item->getWarnings()[0]->getMessage();
        $this->assertStringContainsString('1 relations nécessitent une intervention.', $message);
        $this->assertStringContainsString('La clé est manquante.', $message);
        $this->assertStringContainsString('Cette vérification examine uniquement la structure.', $message);
        $this->assertStringNotContainsString('{count}', $message);
        $this->assertStringNotContainsString('{command}', $message);
    }

    private function fixture(bool $missingContentKey = false, array $translations = []): DiagnosticsService
    {
        DB::statement('CREATE TABLE craft_freeform_submissions_contact_1 (id INTEGER PRIMARY KEY)');

        $tables = [];
        $indexes = [];
        foreach ((new DatabaseIntegrity())->getDefinitions() as $definition) {
            $name = SoftSchema::rawName($definition['table']);
            $tables[$name] ??= [];
            $tables[$name] = array_values(array_unique(array_merge($tables[$name], $definition['columns'])));
            foreach ($definition['indexes'] as $index) {
                $indexes[$name][] = [
                    'name' => implode('_', $index['columns']).($index['primary'] ? '_pk' : ''),
                    'columns' => $index['columns'],
                    'type' => $index['primary'] ? 'primary' : 'btree',
                    'unique' => $index['unique'],
                    'primary' => $index['primary'],
                ];
            }
        }

        $keys = [];
        foreach ((new ForeignKeyRepair())->getDefinitions() as $definition) {
            [, $source, $columns, $target, $referenceColumns, $onDelete, $onUpdate] = $definition;
            $source = SoftSchema::rawName($source);
            $target = SoftSchema::rawName($target);
            foreach ([$source => $columns, $target => $referenceColumns] as $name => $tableColumns) {
                $tables[$name] ??= [];
                $tables[$name] = array_values(array_unique(array_merge($tables[$name], (array) $tableColumns)));
            }
            if ($missingContentKey && 'craft_freeform_submissions_contact_1' === $source) {
                continue;
            }
            $keys[$source][] = [
                'name' => 'fk_'.\count($keys),
                'columns' => (array) $columns,
                'foreign_schema' => null,
                'foreign_table' => $target,
                'foreign_columns' => (array) $referenceColumns,
                'on_delete' => $onDelete,
                'on_update' => $onUpdate,
            ];
        }

        foreach ($tables as $rawName => $columns) {
            if ('craft_freeform_submissions_contact_1' === $rawName) {
                continue;
            }
            DB::statement('CREATE TABLE '.$rawName.' ('.implode(', ', array_map(static fn ($c) => SoftSchema::quoteColumn($c).' INTEGER', $columns)).')');
            if ('craft_freeform_forms' === $rawName) {
                DB::table('freeform_forms')->insert(['id' => 1]);
            }
        }

        $builder = DB::connection()->getSchemaBuilder();
        Schema::swap(new class($builder, $indexes, $keys) {
            public function __construct(
                private object $builder,
                private array $indexes,
                private array $keys,
            ) {}

            public function getIndexes(string $table): array
            {
                return $this->indexes[SoftSchema::rawName($table)] ?? [];
            }

            public function getForeignKeys(string $table): array
            {
                return $this->keys[SoftSchema::rawName($table)] ?? [];
            }

            public function __call(string $name, array $arguments): mixed
            {
                return $this->builder->{$name}(...$arguments);
            }
        });

        $twig = new Environment(new ArrayLoader(), ['autoescape' => 'html']);
        $twig->addFilter(new TwigFilter('t', static function ($message, $category = null, array $params = []) use ($translations) {
            $replacements = [];
            foreach ($params as $key => $value) {
                $replacements['{'.$key.'}'] = $value;
            }

            return strtr($translations[$message] ?? $message, $replacements);
        }));
        $view = new class($twig) {
            public function __construct(private Environment $twig) {}

            public function renderString(string $template, array $variables = []): string
            {
                return $this->twig->createTemplate($template)->render($variables);
            }

            public function renderTwigString(string $template, array $variables = []): string
            {
                return $this->renderString($template, $variables);
            }
        };
        \Craft::$app = new class($view) {
            public function __construct(public object $view) {}

            public function getView(): object
            {
                return $this->view;
            }
        };

        return (new \ReflectionClass(DiagnosticsService::class))->newInstanceWithoutConstructor();
    }
}
