<?php

namespace Solspace\Freeform\Tests\Services;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(ActivityService::class)]
class ActivityAlertCountTest extends TestCase
{
    use UsesCraft6Container;

    private ActivityService $service;

    protected function setUp(): void
    {
        Schema::dropIfExists('freeform_activity');
        Schema::create('freeform_activity', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('resolvedAt')->nullable();
            $table->string('category')->nullable();
            $table->string('level')->nullable();
            $table->string('dateCreated')->nullable();
        });
        $settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
        $settings->activityRetentionDays = 30;
        $provider = $this->createStub(SettingsService::class);
        $provider->method('getSettingsModel')->willReturn($settings);
        $this->service = $this->getMockBuilder(ActivityService::class)->onlyMethods(['getSettingsService'])->getMock();
        $this->service->method('getSettingsService')->willReturn($provider);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('freeform_activity');
    }

    public function testWarningsExcludeSpamValidationOtherSeveritiesAndExpiredEvents(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $old = gmdate('Y-m-d H:i:s', time() - 86400 * 31);
        DB::table('freeform_activity')->insert([
            ['category' => 'system', 'level' => 'warning', 'dateCreated' => $now],
            ['category' => 'system', 'level' => 'warning', 'dateCreated' => $now],
            ['category' => 'spam', 'level' => 'warning', 'dateCreated' => $now],
            ['category' => 'submissions', 'level' => 'warning', 'dateCreated' => $now],
            ['category' => 'system', 'level' => 'warning', 'dateCreated' => $old],
            ['category' => 'system', 'level' => 'error', 'dateCreated' => $now],
            ['category' => 'email', 'level' => 'error', 'dateCreated' => $now],
            ['category' => 'integrations', 'level' => 'error', 'dateCreated' => $old],
        ]);
        self::assertSame(2, $this->service->getOperationalWarningCount());
        self::assertSame(2, $this->service->getErrorCount());
        DB::table('freeform_activity')->delete();
        $this->service->invalidateErrorCount();
        self::assertSame(0, $this->service->getOperationalWarningCount());
        self::assertSame(0, $this->service->getErrorCount());
    }

    public function testUnavailableActivityTableDoesNotBreakDashboardAlerts(): void
    {
        Schema::dropIfExists('freeform_activity');
        self::assertSame(0, $this->service->getOperationalWarningCount());
        self::assertSame(0, $this->service->getErrorCount());
    }
}
