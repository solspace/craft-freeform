<?php

namespace Solspace\Freeform\Tests\Services\Integrations;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\ScheduledConnectionChecksBundle;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\OpenAI\BaseOpenAIIntegration;
use Solspace\Freeform\Jobs\CheckIntegrationsJob;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Services\Integrations\ConnectionCheckRunner;
use Solspace\Freeform\Services\Integrations\ConnectionCheckStatus;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\Integrations\ScheduledConnectionChecks;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

/**
 * @coversNothing
 */
class ScheduledConnectionChecksTest extends TestCase
{
    use UsesCraft6Container;

    public function testQueueChecksOnlyDueConnectedIntegrationsInASingleBatch(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('SQLite is required for the scheduled connection check test.');
        }

        DB::statement('CREATE TABLE freeform_integration_checks (
            "integrationId" integer PRIMARY KEY, fingerprint text NOT NULL,
            "checkedAt" bigint NOT NULL, failed boolean NOT NULL, "failedSince" bigint, summary text,
            "dateCreated" datetime NOT NULL, "dateUpdated" datetime NOT NULL, uid text NOT NULL
        )');
        Cache::swap(new Repository(new ArrayStore()));
        (new \ReflectionProperty(app(), 'isRunningInConsole'))->setValue(app(), false);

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

        $checks = ConnectionCheckStatus::fromCraft();
        $now = ConnectionCheckStatus::checkTimestamp();
        $checks->record($models[0], 'authorized', null, $now - 23 * 3600 * 1_000_000);
        $checks->record($models[1], 'authorized', null, $now - 25 * 3600 * 1_000_000);

        $job = null;
        $queue = $this->createMock(FreeformQueueHandler::class);
        $queue->expects(self::once())->method('push')->with(
            self::isInstanceOf(CheckIntegrationsJob::class),
            self::greaterThanOrEqual(2048),
        )->willReturnCallback(static function (CheckIntegrationsJob $pushed) use (&$job): void {
            $job = $pushed;
        });
        app()->instance(FreeformQueueHandler::class, $queue);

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

        app()->instance(Freeform::class, $plugin);
        $scheduled = new ScheduledConnectionChecks($runner);
        new ScheduledConnectionChecksBundle($scheduled);
        $event = new RequestHandled(Request::create('/'), new Response());

        Event::dispatch($event);
        Event::dispatch($event);
        self::assertInstanceOf(CheckIntegrationsJob::class, $job);
        $scheduled->checkBatch('expired-token');
        self::assertSame([], $attempts);
        $scheduled->checkBatch($job->token);
        $scheduled->checkBatch($job->token);
        Event::dispatch($event);
        self::assertSame([2, 3, 4, 5, 6], $attempts);
    }
}
