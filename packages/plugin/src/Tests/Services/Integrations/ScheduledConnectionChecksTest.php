<?php

namespace Solspace\Freeform\Tests\Services\Integrations;

use craft\web\Application;
use craft\web\Request;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\ScheduledConnectionChecksBundle;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\OpenAI\BaseOpenAIIntegration;
use Solspace\Freeform\Jobs\CheckIntegrationsJob;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Services\Integrations\ConnectionCheckRunner;
use Solspace\Freeform\Services\Integrations\ConnectionCheckStatus;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\Integrations\ScheduledConnectionChecks;
use Solspace\Freeform\Services\SettingsService;
use yii\base\Event;
use yii\base\Security;
use yii\caching\ArrayCache;
use yii\db\Connection;
use yii\mutex\Mutex;
use yii\queue\Queue;

/**
 * @coversNothing
 */
class ScheduledConnectionChecksTest extends TestCase
{
    public function testQueueChecksOnlyDueConnectedIntegrationsInASingleBatch(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('SQLite is required for the scheduled connection check test.');
        }

        $db = new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null]);
        $db->createCommand()->createTable('{{%freeform_integration_checks}}', [
            'integrationId' => 'integer PRIMARY KEY',
            'fingerprint' => 'string NOT NULL',
            'checkedAt' => 'bigint NOT NULL',
            'failed' => 'boolean NOT NULL',
            'failedSince' => 'bigint',
            'summary' => 'string',
            'dateCreated' => 'datetime NOT NULL',
            'dateUpdated' => 'datetime NOT NULL',
        ])->execute();

        $models = [];
        foreach (range(1, 8) as $id) {
            $integration = $this->createMock(BaseOpenAIIntegration::class);
            $model = $this->createPartialMock(IntegrationModel::class, ['getIntegrationObject']);
            $model->id = $id;
            $model->uid = 'connection-'.$id;
            $model->enabled = true;
            $model->connectionEstablished = 8 !== $id;
            $model->class = BaseOpenAIIntegration::class;
            $model->method('getIntegrationObject')->willReturn($integration);
            $models[] = $model;
        }

        $mutex = $this->createMock(Mutex::class);
        $mutex->method('acquire')->willReturn(true);
        $checks = new ConnectionCheckStatus($db, 'test-key', $mutex);
        $now = ConnectionCheckStatus::checkTimestamp();
        $checks->record($models[0], 'authorized', null, $now - 23 * 3600 * 1_000_000);
        $checks->record($models[1], 'authorized', null, $now - 25 * 3600 * 1_000_000);

        $queue = $this->createMock(Queue::class);
        $queue->method('priority')->willReturnSelf();
        $queue->method('delay')->willReturnSelf();
        $queue->method('ttr')->willReturnSelf();
        $job = null;
        $queue->expects(self::once())->method('push')->willReturnCallback(static function (CheckIntegrationsJob $pushed) use (&$job): string {
            $job = $pushed;

            return 'job-id';
        });

        $settings = $this->createMock(SettingsService::class);
        $integrations = $this->createMock(IntegrationsService::class);
        $integrations->method('getConnectedIntegrationsForChecks')->willReturn($models);
        $plugin = $this->createMock(Freeform::class);
        $plugin->isInstalled = true;
        $plugin->method('__get')->willReturnMap([['settings', $settings], ['integrations', $integrations]]);
        $runner = $this->createMock(ConnectionCheckRunner::class);
        $attempts = [];
        $runner->expects(self::exactly(5))->method('run')->willReturnCallback(static function (IntegrationModel $model, BaseOpenAIIntegration $integration, bool $background) use (&$attempts): array {
            self::assertTrue($background);
            $attempts[] = $model->id;

            return ['status' => 'authorized'];
        });

        $previousCraftApp = \Craft::$app;
        $previousYiiApp = \Yii::$app;
        $request = $this->createConfiguredMock(Request::class, ['getIsConsoleRequest' => false]);
        \Craft::$app = \Yii::$app = new class($db, $mutex, $queue, $request, $plugin) {
            public array $loadedModules;
            private ArrayCache $cache;

            public function __construct(private Connection $db, private Mutex $mutex, private Queue $queue, private Request $request, Freeform $plugin)
            {
                $this->loadedModules = [Freeform::class => $plugin];
                $this->cache = new ArrayCache();
            }

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getCache(): ArrayCache
            {
                return $this->cache;
            }

            public function getMutex(): Mutex
            {
                return $this->mutex;
            }

            public function getQueue(): Queue
            {
                return $this->queue;
            }

            public function getRequest(): Request
            {
                return $this->request;
            }

            public function getSecurity(): Security
            {
                return new Security();
            }

            public function getConfig(): object
            {
                return new class {
                    public function getGeneral(): object
                    {
                        return (object) ['securityKey' => 'test-key'];
                    }
                };
            }
        };

        try {
            $scheduled = new ScheduledConnectionChecks($runner);
            $bundle = new ScheduledConnectionChecksBundle($scheduled);
            Event::trigger(Application::class, Application::EVENT_AFTER_REQUEST);
            Event::trigger(Application::class, Application::EVENT_AFTER_REQUEST);
            self::assertInstanceOf(CheckIntegrationsJob::class, $job);
            $scheduled->checkBatch('expired-token');
            self::assertSame([], $attempts);
            $scheduled->checkBatch($job->token);
            $scheduled->checkBatch($job->token);
            Event::trigger(Application::class, Application::EVENT_AFTER_REQUEST);
            self::assertSame([2, 3, 4, 5, 6], $attempts);
        } finally {
            if (isset($bundle)) {
                Event::off(Application::class, Application::EVENT_AFTER_REQUEST, [$bundle, 'enqueueChecks']);
            }
            \Craft::$app = $previousCraftApp;
            \Yii::$app = $previousYiiApp;
        }
    }
}
