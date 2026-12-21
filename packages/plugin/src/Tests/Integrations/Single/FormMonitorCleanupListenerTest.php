<?php

namespace Solspace\Freeform\Tests\Integrations\Single;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners\Cleanup;
use Solspace\Freeform\Integrations\Single\FormMonitor\Jobs\FormMonitorCleanupJob;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Services\LockService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(Cleanup::class)]
class FormMonitorCleanupListenerTest extends TestCase
{
    use UsesCraft6Container;

    public function testSkipsWhenRunningInConsole(): void
    {
        $provider = $this->createMock(FormMonitorProvider::class);
        $provider->expects(self::never())->method('isFormMonitorEnabled');

        $queue = $this->createMock(FreeformQueueHandler::class);
        $queue->expects(self::never())->method('push');
        app()->instance(FreeformQueueHandler::class, $queue);

        $previousCraft = \Craft::$app ?? null;
        \Craft::$app = (object) ['request' => (object) ['isConsoleRequest' => true]];

        try {
            new Cleanup($provider);
        } finally {
            \Craft::$app = $previousCraft;
        }
    }

    public function testSkipsBeforeLockingWhenDatabaseQueueTableIsMissing(): void
    {
        config()->set('queue', [
            'default' => 'database',
            'connections' => [
                'database' => ['driver' => 'database', 'table' => 'jobs'],
            ],
        ]);

        $provider = $this->createMock(FormMonitorProvider::class);
        $provider->expects(self::once())->method('isFormMonitorEnabled')->willReturn(true);

        $lock = $this->createMock(LockService::class);
        $lock->expects(self::never())->method('isLocked');
        app()->instance(Freeform::class, (static function () use ($lock): Freeform {
            $plugin = (new \ReflectionClass(Freeform::class))->newInstanceWithoutConstructor();
            $plugin->lock = $lock;

            return $plugin;
        })());

        $queue = $this->createMock(FreeformQueueHandler::class);
        $queue->expects(self::never())->method('push');
        app()->instance(FreeformQueueHandler::class, $queue);

        $previousCraft = \Craft::$app ?? null;
        \Craft::$app = (object) ['request' => (object) ['isConsoleRequest' => false]];

        try {
            new Cleanup($provider);
        } finally {
            \Craft::$app = $previousCraft;
        }
    }

    public function testDispatchesCleanupJobUsingConfiguredQueueDatabase(): void
    {
        config()->set('database.connections.testing_queue', config('database.connections.testing'));
        Schema::connection('testing_queue')->create('jobs', static function (Blueprint $table): void {
            $table->increments('id');
        });
        config()->set('queue', [
            'default' => 'database',
            'connections' => [
                'database' => ['driver' => 'database', 'connection' => 'testing_queue', 'table' => 'jobs'],
            ],
        ]);

        $provider = $this->createMock(FormMonitorProvider::class);
        $provider->expects(self::once())->method('isFormMonitorEnabled')->willReturn(true);

        $lock = $this->createMock(LockService::class);
        $lock->expects(self::once())
            ->method('isLocked')
            ->with('form-monitor-cleanup', 60 * 60 * 24)
            ->willReturn(false)
        ;
        $plugin = (new \ReflectionClass(Freeform::class))->newInstanceWithoutConstructor();
        $plugin->lock = $lock;
        app()->instance(Freeform::class, $plugin);

        $queue = $this->createMock(FreeformQueueHandler::class);
        $queue->expects(self::once())
            ->method('push')
            ->with(self::isInstanceOf(FormMonitorCleanupJob::class))
        ;
        app()->instance(FreeformQueueHandler::class, $queue);

        $previousCraft = \Craft::$app ?? null;
        \Craft::$app = (object) ['request' => (object) ['isConsoleRequest' => false]];

        try {
            new Cleanup($provider);
        } finally {
            \Craft::$app = $previousCraft;
        }
    }
}
