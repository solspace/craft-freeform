<?php

namespace Solspace\Freeform\Tests\Library\Database;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Console\Commands\DatabaseDeleteOrphansCommand;
use Solspace\Freeform\Console\Commands\DatabaseRepairForeignKeysCommand;
use Solspace\Freeform\Library\Database\ForeignKeyRepair;
use Solspace\Freeform\Library\Database\OrphanCleanup;
use Solspace\Freeform\Library\Database\SoftSchema;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Set FREEFORM_TEST_MYSQL_DSN or FREEFORM_TEST_PGSQL_DSN to run live tests;
 * matching _USER and _PASSWORD variables supply the credentials.
 * Creates and removes only tables with a random test prefix.
 */
#[Group('database-integration')]
#[CoversClass(OrphanCleanup::class)]
#[CoversClass(DatabaseDeleteOrphansCommand::class)]
#[CoversClass(DatabaseRepairForeignKeysCommand::class)]
class OrphanCleanupIntegrationTest extends TestCase
{
    private Connection $db;
    private array $tables = [];
    private array $functions = [];
    private Container $previousLaravelContainer;
    private $previousFacadeApplication;
    private bool $applicationReplaced = false;

    protected function tearDown(): void
    {
        try {
            if (isset($this->db)) {
                // Test tables may have surviving or newly repaired constraints.
                if ('mysql' === $this->db->getDriverName()) {
                    $this->db->statement('SET FOREIGN_KEY_CHECKS = 0');
                }
                foreach (array_reverse($this->tables) as $table) {
                    $this->db->statement('DROP TABLE IF EXISTS '.$this->quoteIdentifier($table).(('mysql' === $this->db->getDriverName()) ? '' : ' CASCADE'));
                }
                foreach ($this->functions as $function) {
                    $this->db->statement('DROP FUNCTION IF EXISTS '.$this->quoteIdentifier($function).'()');
                }
                $this->db->disconnect();
            }
        } finally {
            if ($this->applicationReplaced) {
                Facade::clearResolvedInstances();
                Facade::setFacadeApplication($this->previousFacadeApplication);
                Container::setInstance($this->previousLaravelContainer);
            }
        }
    }

    #[DataProvider('databases')]
    public function testCommandPreviewCleanupAndRepair(string $driver): void
    {
        $this->connect($driver);
        $this->seed();
        $before = $this->snapshot();

        [$code, $output] = $this->command('delete-orphans');
        $this->assertSame(Command::FAILURE, $code, $output);
        $this->assertStringContainsString('Rows to delete: 22', $output);
        $this->assertStringContainsString('References to clear: 3', $output);
        $this->assertSame($before, $this->snapshot());

        [$code, $output] = $this->command('delete-orphans', ['apply' => '1', 'dry-run' => '1']);
        $this->assertSame(Command::FAILURE, $code, $output);
        $this->assertSame($before, $this->snapshot());

        [$code, $output] = $this->command('delete-orphans', ['apply' => '1']);
        $this->assertSame(Command::SUCCESS, $code, $output);
        $this->assertStringContainsString('Deleted rows: 22', $output);
        $this->assertStringContainsString('Cleared references: 3', $output);
        $this->assertSame([1, 6], $this->ids('freeform_submissions'));
        $this->assertSame([1, 6], $this->ids('freeform_submissions_contact_1'));
        $this->assertSame([1, 6, 9], $this->ids('freeform_submissions_tracking_parameters'));
        $this->assertSame([1], $this->ids('freeform_integrations_queue'));
        $this->assertSame([1], $this->ids('freeform_forms_layouts'));
        $this->assertSame([1], $this->ids('freeform_forms_rows'));
        $this->assertSame([1, 2], $this->ids('freeform_forms_fields'));
        $this->assertSame([1, 2], $this->ids('freeform_forms'));
        $this->assertSame([1, 3, 4, 5, 6], $this->ids('elements'));
        $backup = $this->quoteIdentifier('backup_'.$this->db->getTablePrefix().'freeform_submissions_contact_1');
        $this->assertSame(999, (int) $this->db->scalar('SELECT id FROM '.$backup));
        $this->assertNull($this->db->table('freeform_forms_fields')->where('id', 2)->value('rowId'));
        $this->assertNull($this->db->table('freeform_forms')->where('id', 2)->value('createdByUserId'));

        $after = $this->snapshot();
        [$code, $output] = $this->command('delete-orphans', ['apply' => '1']);
        $this->assertSame(Command::SUCCESS, $code, $output);
        $this->assertStringContainsString('Deleted rows: 0', $output);
        $this->assertSame($after, $this->snapshot());

        [$code, $output] = $this->command('repair-foreign-keys', ['apply' => '1']);
        $this->assertSame(Command::SUCCESS, $code, $output);
        $repair = new ForeignKeyRepair();
        foreach ($repair->getDefinitions() as $definition) {
            $this->assertSame('ok', $repair->inspect($definition)['status'], $definition[1]);
        }
        [$code, $output] = $this->command('delete-orphans', ['apply' => '1']);
        $this->assertSame(Command::SUCCESS, $code, $output);
        $this->assertSame($after, $this->snapshot());
    }

    #[DataProvider('databases')]
    public function testDatabaseFailureRollsBackEarlierChildDeletes(string $driver): void
    {
        $this->connect($driver);
        $this->seed();
        $before = $this->snapshot();
        $table = $this->quoteIdentifier(SoftSchema::rawName('freeform_submissions'));
        $trigger = $this->quoteIdentifier($this->db->getTablePrefix().'fail_cleanup');
        if ('mysql' === $this->db->getDriverName()) {
            $this->db->statement('CREATE TRIGGER '.$trigger.' BEFORE DELETE ON '.$table." FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'integration cleanup failure'");
        } else {
            $function = $this->db->getTablePrefix().'fail_cleanup_fn';
            $this->functions[] = $function;
            $quoted = $this->quoteIdentifier($function);
            $this->db->statement('CREATE FUNCTION '.$quoted.'() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION \'integration cleanup failure\'; END; $$');
            $this->db->statement('CREATE TRIGGER '.$trigger.' BEFORE DELETE ON '.$table.' FOR EACH ROW EXECUTE FUNCTION '.$quoted.'()');
        }

        [$code, $output] = $this->command('delete-orphans', ['apply' => '1']);
        $this->assertSame(Command::FAILURE, $code, $output);
        $this->assertStringContainsString('integration cleanup failure', $output);
        $this->assertStringContainsString('No cleanup changes were committed', $output);
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('databases')]
    public function testSurvivingForeignKeys(string $driver): void
    {
        $this->connect($driver);
        $repair = new ForeignKeyRepair();
        foreach ($repair->getDefinitions() as $definition) {
            if (SoftSchema::rawName($definition[3]) === $this->db->getTablePrefix().'freeform_submissions') {
                $repair->restore($definition);
            }
        }
        $this->insert('elements', [['id' => 1]]);
        $this->insert('freeform_forms', [['id' => 1]]);
        $this->insert('freeform_submissions', [['id' => 1, 'formId' => 1], ['id' => 2, 'formId' => 1]]);
        $this->insert('freeform_submissions_contact_1', [['id' => 1], ['id' => 2]]);
        $this->insert('freeform_submissions_tracking_parameters', [['id' => 1, 'submissionId' => 1], ['id' => 2, 'submissionId' => 2]]);
        [$code, $output] = $this->command('delete-orphans', ['dry-run' => '1']);
        $this->assertSame(Command::FAILURE, $code, $output);
        $this->assertStringContainsString('Rows to delete: 3', $output);
        [$code, $output] = $this->command('delete-orphans', ['apply' => '1']);
        $this->assertSame(Command::SUCCESS, $code, $output);
        $this->assertStringContainsString('Deleted rows: 3', $output);
        $this->assertSame([1], $this->ids('freeform_submissions_contact_1'));
        $this->assertSame([1], $this->ids('freeform_submissions_tracking_parameters'));
    }

    public static function databases(): array
    {
        return ['MySQL' => ['mysql'], 'PostgreSQL' => ['pgsql']];
    }

    private function connect(string $driver): void
    {
        $variable = 'FREEFORM_TEST_'.strtoupper($driver);
        $dsn = getenv($variable.'_DSN');
        if (!$dsn) {
            $this->markTestSkipped('Set '.$variable.'_DSN to run live database integration tests.');
        }
        $this->previousLaravelContainer = Container::getInstance();
        $this->previousFacadeApplication = Facade::getFacadeApplication();
        $laravel = new Application(sys_get_temp_dir());
        $parts = [];
        foreach (explode(';', substr($dsn, strpos($dsn, ':') + 1)) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[$key] = $value;
        }
        $prefix = 'ffit_'.bin2hex(random_bytes(4)).'_';
        $laravel->instance('config', new Repository([
            'database' => ['default' => $driver, 'connections' => [$driver => [
                'driver' => $driver,
                'host' => $parts['host'] ?? '127.0.0.1',
                'port' => $parts['port'] ?? ('mysql' === $driver ? '3306' : '5432'),
                'database' => $parts['dbname'],
                'username' => getenv($variable.'_USER') ?: ('mysql' === $driver ? 'root' : 'postgres'),
                'password' => getenv($variable.'_PASSWORD') ?: '',
                'charset' => 'utf8',
                'prefix' => $prefix,
            ]]],
        ]));
        (new DatabaseServiceProvider($laravel))->register();
        Container::setInstance($laravel);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($laravel);
        $context = new \Illuminate\Log\Context\Repository(new Dispatcher($laravel));
        $context->addHidden('craft.isInstalled', true);
        $laravel->instance(\Illuminate\Log\Context\Repository::class, $context);
        $this->applicationReplaced = true;
        $this->db = $laravel->make('db')->connection();

        // Use every shipped relationship and real schema discovery. The fixture
        // needs FK columns only; no installed Craft site or customer data is used.
        $columns = [];
        foreach ((new ForeignKeyRepair())->getDefinitions() as $definition) {
            foreach ([1 => 2, 3 => 4] as $tableIndex => $columnIndex) {
                $table = SoftSchema::rawName($definition[$tableIndex]);
                foreach ((array) $definition[$columnIndex] as $column) {
                    $columns[$table][$column] = true;
                }
            }
        }
        $columns[$this->db->getTablePrefix().'freeform_submissions_contact_1']['id'] = true;
        $columns['backup_'.$this->db->getTablePrefix().'freeform_submissions_contact_1']['id'] = true;
        foreach ($columns as $table => $fields) {
            $this->tables[] = $table;
            unset($fields['id']);
            $fields = array_merge(['id' => 'INTEGER PRIMARY KEY'], array_fill_keys(array_keys($fields), 'INTEGER NULL'));
            $parts = [];
            foreach ($fields as $name => $type) {
                $parts[] = $this->quoteIdentifier($name).' '.$type;
            }
            $this->db->statement('CREATE TABLE '.$this->quoteIdentifier($table).' ('.implode(', ', $parts).')'.('mysql' === $driver ? ' ENGINE=InnoDB' : ''));
        }
    }

    private function seed(): void
    {
        $this->insert('users', [['id' => 1]]);
        $this->insert('freeform_statuses', [['id' => 1]]);
        $this->insert('elements', array_map(static fn ($id) => ['id' => $id], [1, 3, 4, 5, 6]));
        $this->insert('freeform_forms', [['id' => 1, 'createdByUserId' => 1, 'updatedByUserId' => 1], ['id' => 2, 'createdByUserId' => 999, 'updatedByUserId' => 999]]);
        $this->insert('freeform_submissions', [
            ['id' => 1, 'formId' => 1, 'userId' => 1, 'statusId' => 1],
            ['id' => 2, 'formId' => 1, 'userId' => 1, 'statusId' => 1],
            ['id' => 3, 'formId' => 999, 'userId' => 1, 'statusId' => 1],
            ['id' => 4, 'formId' => 1, 'userId' => 999, 'statusId' => 1],
            ['id' => 5, 'formId' => 1, 'userId' => 1, 'statusId' => 999],
            ['id' => 6, 'formId' => 1, 'userId' => null, 'statusId' => null],
            ['id' => 7, 'formId' => 999, 'userId' => 999, 'statusId' => 999],
        ]);
        $this->insert('freeform_submissions_contact_1', array_map(static fn ($id) => ['id' => $id], range(1, 8)));
        $this->insert('freeform_submissions_tracking_parameters', array_merge(array_map(static fn ($id) => ['id' => $id, 'submissionId' => $id], range(1, 7)), [['id' => 8, 'submissionId' => 999], ['id' => 9, 'submissionId' => null]]));
        $this->insert('freeform_integrations_queue', [['id' => 1, 'submissionId' => 1], ['id' => 2, 'submissionId' => 2], ['id' => 3, 'submissionId' => 999]]);
        $this->insert('freeform_forms_layouts', [['id' => 1, 'formId' => 1], ['id' => 2, 'formId' => 999]]);
        $this->insert('freeform_forms_rows', [['id' => 1, 'formId' => 1, 'layoutId' => 1], ['id' => 2, 'formId' => 1, 'layoutId' => 2]]);
        $this->insert('freeform_forms_fields', [['id' => 1, 'formId' => 1, 'rowId' => 1], ['id' => 2, 'formId' => 1, 'rowId' => 2], ['id' => 3, 'formId' => 999, 'rowId' => null]]);
        $backup = $this->quoteIdentifier('backup_'.$this->db->getTablePrefix().'freeform_submissions_contact_1');
        $this->db->insert('INSERT INTO '.$backup.' (id) VALUES (?)', [999]);
    }

    private function insert(string $table, array $rows): void
    {
        $this->db->table($table)->insert($rows);
    }

    private function ids(string $table): array
    {
        return $this->db->table($table)->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    private function snapshot(): array
    {
        $rows = [];
        foreach ($this->tables as $table) {
            $rows[$table] = array_map(static fn (object $row): array => (array) $row, $this->db->select('SELECT * FROM '.$this->quoteIdentifier($table).' ORDER BY id'));
        }

        return $rows;
    }

    private function quoteIdentifier(string $identifier): string
    {
        return $this->db->getQueryGrammar()->wrap($identifier);
    }

    private function command(string $action, array $options = []): array
    {
        $class = match ($action) {
            'delete-orphans' => DatabaseDeleteOrphansCommand::class,
            'repair-foreign-keys' => DatabaseRepairForeignKeysCommand::class,
            default => throw new \InvalidArgumentException('Unknown database action: '.$action),
        };

        $inputOptions = [];
        foreach ($options as $key => $value) {
            $flag = str_starts_with((string) $key, '--') ? (string) $key : '--'.$key;
            if ('1' === (string) $value || true === $value) {
                $inputOptions[$flag] = true;
            } elseif ('0' === (string) $value || false === $value) {
                continue;
            } else {
                $inputOptions[$flag] = $value;
            }
        }

        // Artisan aliases still accept dry-run / apply as boolean options.
        if (isset($inputOptions['--dry-run'])) {
            // keep
        } elseif (isset($options['dry-run']) || isset($options['dryRun'])) {
            $inputOptions['--dry-run'] = true;
        }

        $command = new $class();
        $command->setLaravel(app());
        $buffer = new BufferedOutput();
        $code = $command->run(new ArrayInput($inputOptions), $buffer);

        return [$code, $buffer->fetch()];
    }
}
