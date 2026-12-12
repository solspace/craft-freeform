<?php

namespace Solspace\Freeform\Tests\Migrations;

use craft\db\Command;
use craft\db\Connection;
use craft\db\mysql\Schema;
use craft\db\Query;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\AI\AiFieldFailures;
use Solspace\Freeform\migrations\m261201_180000_AddAiFieldFailures;
use Solspace\Freeform\migrations\m261212_120000_AddAiFieldFailuresPrimaryKey;

#[Group('database-integration')]
#[CoversClass(m261201_180000_AddAiFieldFailures::class)]
#[CoversClass(m261212_120000_AddAiFieldFailuresPrimaryKey::class)]
#[CoversClass(AiFieldFailures::class)]
class AddAiFieldFailuresTest extends TestCase
{
    private const SUBMISSIONS = '{{%freeform_submissions}}';
    private const FIELDS = '{{%freeform_forms_fields}}';
    private const FAILURES = '{{%freeform_ai_field_failures}}';
    private const FAILURE_COLUMNS = ['submissionId', 'fieldId', 'reasonCode', 'dateCreated', 'dateUpdated', 'uid'];

    private Connection $db;
    private mixed $previousApp;
    private string $driver;
    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();

        $driver = getenv('FREEFORM_TEST_DB_DRIVER');
        if (!$driver) {
            self::markTestSkipped('Set FREEFORM_TEST_DB_DRIVER to run the database integration tests.');
        }

        $database = getenv('FREEFORM_TEST_DB_NAME');
        self::assertNotEmpty($database, 'Set FREEFORM_TEST_DB_NAME to a dedicated test database.');
        $this->driver = $driver;
        $this->prefix = 'ffit_'.bin2hex(random_bytes(4)).'_';
        $host = getenv('FREEFORM_TEST_DB_HOST') ?: '127.0.0.1';
        $socket = getenv('FREEFORM_TEST_DB_SOCKET') ?: '';
        $postgres = 'pgsql' === $driver;
        $port = getenv('FREEFORM_TEST_DB_PORT') ?: ($postgres ? '5432' : '3306');
        $dsn = match (true) {
            $postgres => 'pgsql:host='.($socket ?: $host).";port={$port};dbname={$database}",
            '' !== $socket => "mysql:unix_socket={$socket};dbname={$database}",
            default => "mysql:host={$host};port={$port};dbname={$database}",
        };
        $this->db = new Connection([
            'dsn' => $dsn,
            'username' => getenv('FREEFORM_TEST_DB_USER') ?: ($postgres ? 'postgres' : 'root'),
            'password' => getenv('FREEFORM_TEST_DB_PASSWORD') ?: '',
            'tablePrefix' => $this->prefix,
            'schemaCache' => null,
            'enableLogging' => false,
            'enableProfiling' => false,
            'schemaMap' => ['mysql' => Schema::class, 'pgsql' => \craft\db\pgsql\Schema::class],
            'commandMap' => ['mysql' => Command::class, 'pgsql' => Command::class],
        ]);

        $this->previousApp = \Craft::$app;
        \Craft::$app = new class($this->db) {
            public function __construct(private Connection $db) {}

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getIsInstalled(): bool
            {
                return false;
            }

            public function getConfig(): object
            {
                return new class {
                    public string $collation = 'utf8mb4_unicode_ci';

                    public function getDb(): self
                    {
                        return $this;
                    }

                    public function getCharset(): string
                    {
                        return 'utf8mb4';
                    }
                };
            }
        };

        ob_start();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->db)) {
                try {
                    if ($this->db->getIsActive()) {
                        foreach ([self::FAILURES, self::FIELDS, self::SUBMISSIONS] as $table) {
                            $this->db->createCommand('DROP TABLE IF EXISTS '.$this->db->quoteTableName($table))->execute();
                        }
                    }
                } finally {
                    ob_end_clean();
                    $this->db->close();
                    \Craft::$app = $this->previousApp;
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    public function testCreatesTableBeforeRepair(): void
    {
        if ('mysql' === $this->driver) {
            $this->execute('SET SESSION sql_require_primary_key = ON');
        }

        $this->createParents();
        self::assertTrue((new m261201_180000_AddAiFieldFailures(['db' => $this->db]))->up(true));
        self::assertSame(['id'], $this->primaryKey());

        $this->repair();
        AiFieldFailures::save(1, 1, ActivityContext::AI_FAILED);
        self::assertGreaterThan(0, (int) $this->failures()->select('id')->scalar($this->db));
    }

    public function testRepairsPopulatedTableAndPreservesFailureBehavior(): void
    {
        $this->createLegacyTable();
        AiFieldFailures::save(1, 1, ActivityContext::AI_FAILED);
        AiFieldFailures::save(2, 2, ActivityContext::AI_FAILED);

        $rows = fn () => $this->failures()->select(self::FAILURE_COLUMNS)->orderBy('submissionId')->all($this->db);
        $before = $rows();
        self::assertCount(2, $before);
        $schema = $this->db->getSchema();
        $getIndexes = static fn (): array => array_column(array_filter(
            $schema->getTableIndexes(self::FAILURES, true),
            static fn ($index): bool => !$index->isPrimary,
        ), null, 'name');
        $getForeignKeys = static fn (): array => array_column($schema->getTableForeignKeys(self::FAILURES, true), null, 'name');
        $indexes = $getIndexes();
        $foreignKeys = $getForeignKeys();
        self::assertSame([], $this->primaryKey());
        self::assertCount(2, $foreignKeys);

        if ('mysql' === $this->driver) {
            $this->execute('SET SESSION sql_require_primary_key = ON');
            if ($this->hasGipkSupport()) {
                $this->execute('SET SESSION sql_generate_invisible_primary_key = ON');
            }
        }

        $this->repair();
        self::assertSame(['id'], $this->primaryKey());
        self::assertSame($before, $rows());
        self::assertEquals($indexes, $getIndexes());
        self::assertEquals($foreignKeys, $getForeignKeys());
        if ('mysql' === $this->driver) {
            self::assertSame(1, (int) $this->db->createCommand('SELECT @@SESSION.sql_require_primary_key')->queryScalar());
        }
        if ('pgsql' === $this->driver) {
            self::assertIsString($this->db->createCommand('SELECT pg_get_serial_sequence(:table, :column)', [
                ':table' => $this->db->getTableSchema(self::FAILURES)->name,
                ':column' => 'id',
            ])->queryScalar());
            self::assertNotNull($this->db->getTableSchema(self::FAILURES)->sequenceName);
        }

        $ids = fn () => array_map('intval', $this->failures()->select('id')->orderBy('submissionId')->column($this->db));
        $originalIds = $ids();
        self::assertGreaterThan(0, min($originalIds));
        self::assertCount(2, array_unique($originalIds));
        $this->repair();
        self::assertSame($originalIds, $ids());

        AiFieldFailures::save(1, 1, ActivityContext::AI_EMPTY_RESPONSE);
        $first = $this->failures()->where(['submissionId' => 1, 'fieldId' => 1])->one($this->db);
        self::assertSame($originalIds[0], (int) $first['id']);
        self::assertSame(ActivityContext::AI_EMPTY_RESPONSE, (int) $first['reasonCode']);
        self::assertSame(2, (int) $this->failures()->count('*', $this->db));

        AiFieldFailures::save(1, 2, ActivityContext::AI_FAILED);
        $newId = $this->failures()->select('id')->where(['submissionId' => 1, 'fieldId' => 2])->scalar($this->db);
        self::assertGreaterThan(max($originalIds), (int) $newId);

        $this->db->createCommand()->delete(self::FIELDS, ['id' => 1])->execute();
        self::assertSame(2, (int) $this->failures()->count('*', $this->db));
        self::assertFalse($this->failures()->where(['fieldId' => 1])->exists($this->db));
        $this->db->createCommand()->delete(self::SUBMISSIONS, ['id' => 1])->execute();
        self::assertSame(1, (int) $this->failures()->count('*', $this->db));
        self::assertSame($originalIds[1], (int) $this->failures()->select('id')->scalar($this->db));
        AiFieldFailures::save(2, 2, null);
        self::assertSame(0, (int) $this->failures()->count('*', $this->db));
    }

    public function testPreservesExistingCompositePrimaryKey(): void
    {
        $this->createLegacyTable(withPrimaryKey: true);
        AiFieldFailures::save(1, 1, ActivityContext::AI_FAILED);

        $this->repair();

        self::assertSame(['submissionId', 'fieldId'], $this->primaryKey());
        self::assertArrayNotHasKey('id', $this->db->getTableSchema(self::FAILURES, true)->columns);
        self::assertSame(1, (int) $this->failures()->count('*', $this->db));
    }

    public function testPreservesGeneratedInvisiblePrimaryKeyAndRestoresVisibility(): void
    {
        if (!$this->hasGipkSupport()) {
            self::markTestSkipped('Generated invisible primary keys require MySQL 8.0.30 or later.');
        }

        $this->execute('SET SESSION sql_generate_invisible_primary_key = ON');
        $this->execute('SET SESSION sql_require_primary_key = ON');
        $this->createLegacyTable();
        AiFieldFailures::save(1, 1, ActivityContext::AI_FAILED);
        self::assertSame(['my_row_id'], $this->primaryKey());
        $rowId = (int) $this->failures()->select('my_row_id')->scalar($this->db);
        $this->execute('SET SESSION show_gipk_in_create_table_and_information_schema = OFF');
        self::assertSame([], $this->primaryKey());

        $this->repair();

        self::assertSame(0, (int) $this->db->createCommand('SELECT @@SESSION.show_gipk_in_create_table_and_information_schema')->queryScalar());
        self::assertSame(1, (int) $this->db->createCommand('SELECT @@SESSION.sql_require_primary_key')->queryScalar());
        self::assertSame(1, (int) $this->db->createCommand('SELECT @@SESSION.sql_generate_invisible_primary_key')->queryScalar());
        $this->execute('SET SESSION show_gipk_in_create_table_and_information_schema = ON');
        self::assertSame(['my_row_id'], $this->primaryKey());
        self::assertArrayNotHasKey('id', $this->db->getTableSchema(self::FAILURES, true)->columns);
        self::assertSame($rowId, (int) $this->failures()->select('my_row_id')->scalar($this->db));
    }

    public function testReportsMissingTable(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('AI field failures table is missing');

        $this->repair();
    }

    public function testRefusesToReplaceUnexpectedIdColumn(): void
    {
        $migration = new m261201_180000_AddAiFieldFailures(['db' => $this->db]);
        $migration->createTable(self::FAILURES, ['id' => $migration->string()]);
        $this->db->createCommand()->insert(self::FAILURES, ['id' => 'custom-id'])->execute();

        try {
            $this->repair();
            self::fail('The migration accepted a non-primary id column.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('has an id column but no primary key', $exception->getMessage());
        }

        self::assertSame([], $this->primaryKey());
        self::assertSame('custom-id', $this->failures()->select('id')->scalar($this->db));
    }

    private function createParents(): void
    {
        $migration = new m261201_180000_AddAiFieldFailures(['db' => $this->db]);
        foreach ([self::SUBMISSIONS, self::FIELDS] as $table) {
            $migration->createTable($table, ['id' => $migration->primaryKey()]);
            $this->db->createCommand()->batchInsert($table, ['id'], [[1], [2]])->execute();
        }
    }

    private function createLegacyTable(bool $withPrimaryKey = false): void
    {
        $this->createParents();
        $migration = new m261201_180000_AddAiFieldFailures(['db' => $this->db]);
        $columns = [
            'submissionId' => $migration->integer()->notNull(),
            'fieldId' => $migration->integer()->notNull(),
            'reasonCode' => $migration->smallInteger()->notNull(),
            'dateCreated' => $migration->dateTime()->notNull(),
            'dateUpdated' => $migration->dateTime()->notNull(),
            'uid' => $migration->uid(),
        ];
        $pair = ['submissionId', 'fieldId'];
        if ($withPrimaryKey) {
            $columns[] = 'PRIMARY KEY ([[submissionId]], [[fieldId]])';
        }
        $migration->createTable(self::FAILURES, $columns);
        $migration->createIndex($this->prefix.'failures_pair', self::FAILURES, $pair, true);
        $migration->addForeignKey($this->prefix.'failures_submission', self::FAILURES, 'submissionId', self::SUBMISSIONS, 'id', 'CASCADE');
        $migration->addForeignKey($this->prefix.'failures_field', self::FAILURES, 'fieldId', self::FIELDS, 'id', 'CASCADE');
    }

    private function primaryKey(): array
    {
        return $this->db->getSchema()->getTablePrimaryKey(self::FAILURES, true)?->columnNames ?? [];
    }

    private function failures(): Query
    {
        return (new Query())->from(self::FAILURES);
    }

    private function repair(): void
    {
        self::assertTrue((new m261212_120000_AddAiFieldFailuresPrimaryKey(['db' => $this->db]))->up(true));
    }

    private function hasGipkSupport(): bool
    {
        return 'mysql' === $this->driver && false !== $this->db->createCommand(
            "SHOW SESSION VARIABLES WHERE Variable_name = 'sql_generate_invisible_primary_key'"
        )->queryOne();
    }

    private function execute(string $sql): void
    {
        $this->db->createCommand($sql)->execute();
    }
}
