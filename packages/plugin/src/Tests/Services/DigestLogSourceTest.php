<?php

namespace Solspace\Freeform\Tests\Services;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\LoggerService;
use Solspace\Freeform\Services\Pro\DigestService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use yii\db\Connection;

#[CoversClass(DigestService::class)]
class DigestLogSourceTest extends TestCase
{
    use UsesCraft6Container;

    private mixed $previousApp;
    private mixed $previousYii;
    private string $logPath;
    private Connection $db;
    private Settings $settings;
    private DigestService $digest;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        $this->previousYii = \Yii::$app;
        $this->logPath = sys_get_temp_dir().'/freeform-digest-'.bin2hex(random_bytes(6));
        mkdir($this->logPath);
        $this->db = new Connection(['dsn' => 'sqlite::memory:']);
        Schema::dropIfExists('freeform_activity');
        Schema::create('freeform_activity', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('resolvedAt')->nullable();
            $table->string('event')->nullable();
            $table->string('category')->nullable();
            $table->string('level')->nullable();
            $table->text('metadata')->nullable();
            $table->integer('formId')->nullable();
            $table->integer('submissionId')->nullable();
            $table->string('dateCreated')->nullable();
        });
        $this->settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
        $provider = $this->createStub(SettingsService::class);
        $provider->method('getSettingsModel')->willReturn($this->settings);
        $activity = $this->getMockBuilder(ActivityService::class)->onlyMethods(['getSettingsService'])->getMock();
        $activity->method('getSettingsService')->willReturn($provider);
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['getSettings', '__get'])->getMock();
        app()->instance(Freeform::class, $plugin);
        $plugin->method('getSettings')->willReturn($this->settings);
        $logger = new LoggerService();
        $plugin->method('__get')->willReturnCallback(static fn ($name) => match ($name) {
            'logger' => $logger, 'activity' => $activity
        });
        \Craft::$app = \Yii::$app = new class($plugin, $this->db, $this->logPath) {
            public array $loadedModules;
            public object $path;

            public function __construct($plugin, private Connection $db, string $path)
            {
                $this->loadedModules = [Freeform::class => $plugin];
                $this->path = new class($path) {
                    public function __construct(private string $path) {}

                    public function getLogPath(): string
                    {
                        return $this->path;
                    }
                };
            }

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getIsInitialized(): bool
            {
                return false;
            }

            public function getConfig(): object
            {
                return new class {
                    public function getGeneral(): object
                    {
                        return (object) ['cpTrigger' => 'admin', 'omitScriptNameInUrls' => true, 'baseCpUrl' => 'https://craft5.test', 'pathParam' => 'p'];
                    }
                };
            }

            public function getRequest(): object
            {
                return new class {
                    public function getIsConsoleRequest(): bool
                    {
                        return true;
                    }
                };
            }
        };
        $this->digest = (new \ReflectionClass(DigestService::class))->newInstanceWithoutConstructor();
    }

    protected function tearDown(): void
    {
        $this->db->close();
        foreach (glob($this->logPath.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->logPath);
        \Craft::$app = $this->previousApp;
        \Yii::$app = $this->previousYii;
    }

    public function testActivityDigestUsesRetainedOperationalEventsAndTheirReviewLinks(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        DB::table('freeform_activity')->insert([
            ['event' => 'email-error', 'category' => 'email', 'level' => 'error', 'metadata' => json_encode(['reasonCode' => ActivityContext::MAIL_REJECTED]), 'dateCreated' => $now],
            ['event' => 'warning', 'category' => 'system', 'level' => 'warning', 'metadata' => '{}', 'dateCreated' => $now],
            ['event' => 'spam', 'category' => 'spam', 'level' => 'warning', 'metadata' => '{}', 'dateCreated' => $now],
            ['event' => 'validation', 'category' => 'submissions', 'level' => 'warning', 'metadata' => '{}', 'dateCreated' => $now],
            ['event' => 'error', 'category' => 'system', 'level' => 'error', 'metadata' => '{}', 'dateCreated' => gmdate('Y-m-d H:i:s', time() - 86400 * 31)],
        ]);
        file_put_contents($this->logPath.'/freeform.log', '['.date('c')."] classic.ERROR: Stale classic failure [] []\n");
        $rows = $this->data(Carbon::now()->subDays(40), Carbon::now()->addMinute());
        self::assertSame(['Warning', 'Error'], array_column($rows, 'level'));
        self::assertStringContainsString('Operational warning', $rows[0]['message']);
        self::assertStringContainsString('Mail transport rejected', $rows[1]['message']);
        self::assertStringContainsString('/admin/freeform/activity?view=events&eventId=1', $rows[1]['url']);
    }

    public function testDisabledLoggingDoesNotReportStaleFiles(): void
    {
        $this->settings->loggingStyle = 'none';
        file_put_contents($this->logPath.'/freeform.log', 'Old Classic errors');
        self::assertSame([], $this->data(Carbon::now()->subDay(), Carbon::now()));
    }

    private function data(Carbon $start, Carbon $end): array
    {
        return (new \ReflectionMethod(DigestService::class, 'getErrorData'))->invoke($this->digest, $start, $end);
    }
}
