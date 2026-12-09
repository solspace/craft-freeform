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

/**
 * Set FREEFORM_TEST_MYSQL_DSN to a dedicated MySQL 8 test database.
 * FREEFORM_TEST_MYSQL_USER and FREEFORM_TEST_MYSQL_PASSWORD supply credentials.
 * The account must be allowed to set the session's sql_require_primary_key.
 */
#[Group('database-integration')]
#[CoversClass(m261201_180000_AddAiFieldFailures::class)]
#[CoversClass(AiFieldFailures::class)]
class AddAiFieldFailuresTest extends TestCase
{
    public function testUpgradeWorksWhenMySqlRequiresPrimaryKeys(): void
    {
        $dsn = getenv('FREEFORM_TEST_MYSQL_DSN');
        if (!$dsn) {
            self::markTestSkipped('Set FREEFORM_TEST_MYSQL_DSN to run the MySQL migration test.');
        }

        $db = new Connection([
            'dsn' => $dsn,
            'username' => getenv('FREEFORM_TEST_MYSQL_USER') ?: 'root',
            'password' => getenv('FREEFORM_TEST_MYSQL_PASSWORD') ?: '',
            'tablePrefix' => 'ffit_'.bin2hex(random_bytes(4)).'_',
            'schemaCache' => null,
            'enableLogging' => false,
            'enableProfiling' => false,
            'schemaMap' => ['mysql' => Schema::class],
            'commandMap' => ['mysql' => Command::class],
        ]);
        $previousApp = \Craft::$app;
        \Craft::$app = new class($db) {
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

        $submissions = '{{%freeform_submissions}}';
        $fields = '{{%freeform_forms_fields}}';
        $failures = '{{%freeform_ai_field_failures}}';

        ob_start();

        try {
            if ($db->getIsMaria()) {
                self::markTestSkipped('MariaDB does not support sql_require_primary_key.');
            }

            $db->createCommand('SET SESSION sql_require_primary_key = ON')->execute();
            self::assertSame(1, (int) $db->createCommand('SELECT @@SESSION.sql_require_primary_key')->queryScalar());

            $migration = new m261201_180000_AddAiFieldFailures(['db' => $db]);
            foreach ([$submissions, $fields] as $table) {
                $migration->createTable($table, ['id' => $migration->primaryKey()]);
                $db->createCommand()->insert($table, ['id' => 1])->execute();
            }

            self::assertTrue($migration->up(true));
            $schema = $db->getTableSchema($failures, true);
            self::assertNotNull($schema);
            self::assertSame(['id'], $schema->primaryKey);

            AiFieldFailures::save(1, 1, ActivityContext::AI_FAILED);
            AiFieldFailures::save(1, 1, ActivityContext::AI_EMPTY_RESPONSE);

            $query = (new Query())->from($failures);
            self::assertSame(1, (int) $query->count('*', $db));
            self::assertSame(ActivityContext::AI_EMPTY_RESPONSE, (int) $query->select('reasonCode')->scalar($db));

            $db->createCommand()->delete($submissions, ['id' => 1])->execute();
            self::assertSame(0, (int) $query->count('*', $db));
        } finally {
            try {
                if ($db->getIsActive()) {
                    foreach ([$failures, $fields, $submissions] as $table) {
                        $db->createCommand('DROP TABLE IF EXISTS '.$db->quoteTableName($table))->execute();
                    }
                }
            } finally {
                ob_end_clean();
                $db->close();
                \Craft::$app = $previousApp;
            }
        }
    }
}
