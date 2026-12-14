<?php

namespace Solspace\Freeform\Tests\Library\Logging;

use craft\web\Request;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as HttpRequest;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\controllers\LogsController;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Settings\Implementations\GeneralSettings;
use Solspace\Freeform\Form\Settings\Settings as FormSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\AiIntegrationInterface;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Activity\ActivityExport;
use Solspace\Freeform\Library\AI\AiFieldFailures;
use Solspace\Freeform\Library\Logging\FreeformLogger;
use Solspace\Freeform\Library\Logging\FreeformLogRecord;
use Solspace\Freeform\Library\Logging\LoggerFactory;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\Ai\AiService;
use Solspace\Freeform\Services\ErrorNotificationsService;
use Solspace\Freeform\Services\LoggerService;
use Solspace\Freeform\Services\MailerService;
use yii\db\Connection;
use yii\web\Response;

#[CoversClass(LoggerFactory::class)]
#[CoversClass(FreeformLogger::class)]
#[CoversClass(LoggerService::class)]
#[CoversClass(AiService::class)]
#[CoversClass(AiFieldFailures::class)]
#[CoversClass(LogsController::class)]
class LoggerRoutingTest extends TestCase
{
    private string $logPath;
    private mixed $previousCraftApp;
    private mixed $previousYiiApp;
    private ErrorNotificationsService $notifications;
    private LoggerService $service;
    private Settings $settings;
    private ActivityService $activity;

    protected function setUp(): void
    {
        $this->previousCraftApp = \Craft::$app;
        $this->previousYiiApp = \Yii::$app;
        $this->logPath = sys_get_temp_dir().'/freeform-logs-'.bin2hex(random_bytes(8));
        mkdir($this->logPath);

        $this->notifications = $this->createMock(ErrorNotificationsService::class);
        $this->settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
        $this->settings->technicalFileLogging = '1';
        $this->settings->loggingStyle = 'classic';
        $this->settings->errorNotificationRecipients = 'qa@example.test';
        $this->activity = $this->createMock(ActivityService::class);
        $this->service = new LoggerService();
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['__get', 'getSettings', 'get'])->getMock();
        $plugin->method('get')->with('activity')->willReturn($this->activity);
        $plugin->method('getSettings')->willReturn($this->settings);
        $plugin->method('__get')->willReturnMap([
            ['errorNotifications', $this->notifications],
            ['logger', $this->service],
        ]);
        \Yii::$app = (object) ['loadedModules' => [Freeform::class => $plugin]];
        \Craft::$app = (object) ['path' => new class($this->logPath) {
            public function __construct(private string $path) {}

            public function getLogPath(): string
            {
                return $this->path;
            }
        }];
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousCraftApp;
        \Yii::$app = $this->previousYiiApp;
        foreach (glob($this->logPath.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->logPath);
    }

    #[TestWith(['freeform-email.log', Logger::DEBUG, 4])]
    #[TestWith(['freeform-email.log', Logger::INFO, 3])]
    #[TestWith(['freeform-email.log', Logger::ERROR, 0])]
    #[TestWith(['freeform-integrations.log', Logger::DEBUG, 4])]
    #[TestWith(['freeform-integrations.log', Logger::INFO, 3])]
    #[TestWith(['freeform-integrations.log', Logger::ERROR, 0])]
    public function testErrorsAreRoutedExclusivelyToTheErrorLog(string $file, int $level, int $expectedDetails): void
    {
        $this->notifications->expects(self::exactly(4))->method('handle')->willReturnCallback(static function (FreeformLogRecord $record) {
            self::assertSame('[redacted]', $record->context['password']);
        });
        $logger = $this->service->getLogger('routing-test', $file, $level);
        foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'] as $severity) {
            $logger->log($severity, $severity.' message', ['password' => 'secret-password']);
        }

        $errors = $this->service->getLogReader()->getLines(20, readFromEnd: false);
        self::assertSame(['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], array_map(static fn ($line) => $line->getLevel(), $errors));
        foreach ($errors as $error) {
            self::assertSame('routing-test', $error->getChannel());
            self::assertSame('[redacted]', $error->getContext()['password']);
            self::assertNotEmpty($error->getExtra()['requestId']);
        }

        $details = $this->service->getLogReader($file)->getLines(20, readFromEnd: false);
        self::assertCount($expectedDetails, $details);
        self::assertSame(\array_slice(['DEBUG', 'INFO', 'NOTICE', 'WARNING'], 4 - $expectedDetails), array_map(static fn ($line) => $line->getLevel(), $details));
        self::assertSame(4, $this->service->getErrorLogLineCount());

        $this->service->clearLogs();
        self::assertSame(0, $this->service->getErrorLogLineCount());
        self::assertCount($expectedDetails, $this->service->getLogReader($file));
    }

    public function testOAuthErrorsIncludeTypedIntegrationAndHttpStatusInActivity(): void
    {
        $this->activity->expects(self::once())->method('record')->with(
            'integration-error',
            null,
            null,
            [
                'httpStatus' => 401,
                'integrationId' => 42,
                'reasonCode' => ActivityContext::INTEGRATION_OAUTH_FAILED,
                'diagnostics' => [
                    'message' => 'OAuth2 token exchange failed',
                    'context' => ['service' => 'Mailchimp', 'code' => 'invalid_client'],
                ],
            ],
            false
        );
        $this->service->getLogger('mailchimp-v3', 'freeform-integrations.log')->error('OAuth2 token exchange failed', [
            'activityIntegrationId' => 42,
            'activityHttpStatus' => 401,
            'activityReason' => ActivityContext::INTEGRATION_OAUTH_FAILED,
            'service' => 'Mailchimp',
            'code' => 'invalid_client',
        ]);
    }

    #[TestWith(['classic', false])]
    #[TestWith(['classic', true])]
    #[TestWith(['activity', false])]
    #[TestWith(['activity', true])]
    #[TestWith(['none', false])]
    #[TestWith(['none', true])]
    public function testPaymentStorageFailuresUseConfiguredLoggingWithoutDuplicateActivityOrAlerts(string $style, bool $optInMissing): void
    {
        $this->settings->loggingStyle = $style;
        $form = $this->createMock(Form::class);
        $form->method('getId')->willReturn(12);
        $form->method('getHandle')->willReturn('checkout');
        $form->method('hasOptInPermission')->willReturn(!$optInMissing);
        $general = new GeneralSettings();
        $general->storeData = $optInMissing;
        $settings = $this->createStub(FormSettings::class);
        $settings->method('getGeneral')->willReturn($general);
        $form->method('getSettings')->willReturn($settings);
        $integration = $this->createMock(Stripe::class);
        $integration->method('getId')->willReturn(22);
        $reason = $optInMissing ? ActivityContext::PAYMENT_STORAGE_OPT_IN_REQUIRED : ActivityContext::PAYMENT_STORAGE_DISABLED;
        $this->activity->expects(self::once())->method('record')
            ->with('integration-error', 12, null, ['integrationId' => 22, 'reasonCode' => $reason])
        ;
        $this->notifications->expects(self::never())->method('handle');
        $loggers = $this->createStub(IntegrationLoggerProvider::class);
        $loggers->method('getLogger')->willReturn($this->service->getLogger('payment-storage-'.$style, 'freeform-integrations.log'));
        $storage = new PaymentStorageService($loggers);

        try {
            $storage->assertCanStore($form, $integration, 'Stripe');
            self::fail('The payment must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('Stripe payments require stored submissions.', $exception->getMessage());
        }
        $errors = $this->service->getLogReader()->getLines(20, readFromEnd: false);
        self::assertCount('classic' === $style ? 1 : 0, $errors);
        if ('classic' === $style) {
            self::assertStringContainsString(ActivityContext::REASONS[$reason][1], $errors[0]->getMessage());
            self::assertSame(12, $errors[0]->getContext()['formId']);
            self::assertSame('checkout', $errors[0]->getContext()['formHandle']);
            self::assertSame(22, $errors[0]->getContext()['integrationId']);
        }
        self::assertCount(0, $this->service->getLogReader('freeform-integrations.log'));
    }

    public function testNotificationFailureWritesOnlySafeFactsToClassicLogAndActivityExport(): void
    {
        $this->notifications->expects(self::never())->method('handle');
        $activityMetadata = [];
        $this->activity->expects(self::once())->method('record')->with('email-error', 12, 42, self::isType('array'))
            ->willReturnCallback(static function ($event, $formId, $submissionId, $metadata) use (&$activityMetadata): void {
                $activityMetadata = $metadata;
            })
        ;
        $logger = $this->service->getLogger('notification-failure-privacy', 'freeform-email.log', Logger::DEBUG);
        $mailer = $this->createPartialMock(MailerService::class, []);
        $mailer->reportNotificationFailure(
            ActivityContext::MAIL_VARIABLES_FAILED,
            12,
            42,
            3,
            1,
            $logger,
            new \TypeError('Private form answer visitor@example.test token=private-token {% include "private-source" %}'),
        );

        $errors = $this->service->getLogReader()->getLines(20, readFromEnd: false);
        self::assertCount(1, $errors);
        self::assertSame('Notification variables could not be prepared', $errors[0]->getMessage());
        self::assertSame(3, $errors[0]->getContext()['notificationId']);
        self::assertCount(0, $this->service->getLogReader('freeform-email.log'));

        $stream = fopen('php://memory', 'w+');

        try {
            ActivityExport::write($stream, [[
                'id' => 1, 'event' => 'email-error', 'formId' => 12, 'submissionId' => 42,
                'dateCreated' => '2026-12-03 19:00:00', 'metadata' => $activityMetadata,
            ]], 'json');
            rewind($stream);
            $export = stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
        self::assertSame(ActivityContext::MAIL_VARIABLES_FAILED, json_decode($export, true)[0]['metadata']['mailStage']);
        $outputs = $export.file_get_contents($this->logPath.'/freeform.log');
        foreach (['Private form answer', 'visitor@example.test', 'private-token', 'private-source'] as $private) {
            self::assertStringNotContainsString($private, $outputs);
        }
    }

    public function testDefaultLoggerWritesEachErrorOnce(): void
    {
        $this->notifications->expects(self::once())->method('handle');
        $logger = $this->service->getLogger('default-test');
        $logger->info('Ignored detail');
        $logger->error('One error');

        self::assertCount(1, $this->service->getLogReader());
        self::assertSame(1, $this->service->getErrorLogLineCount());
    }

    public function testWarningCountsLinkToTheirOwnFilesAndExcludeOtherLevels(): void
    {
        $this->settings->errorNotificationRecipients = '';
        $this->service->getLogger('system-warning', level: Logger::DEBUG)->warning('System warning');
        $email = $this->service->getLogger('email-warning', 'freeform-email.log', Logger::DEBUG);
        $email->warning('Email warning');
        $email->info('Email information');
        $email->error('Email error');
        $integration = $this->service->getLogger('integration-warning', 'freeform-integrations.log', Logger::DEBUG);
        $integration->warning('Integration warning');
        $integration->warning('Another integration warning');
        self::assertSame(['error-log' => 1, 'integrations-log' => 2, 'email-log' => 1], $this->service->getWarningLogCounts());
        $this->service->clearLogs('freeform-email.log');
        self::assertSame(['error-log' => 1, 'integrations-log' => 2], $this->service->getWarningLogCounts());
    }

    public function testTechnicalFilesAreNotRecreatedWhenFileLoggingIsDisabled(): void
    {
        $this->settings->technicalFileLogging = '0';
        $this->notifications->expects(self::once())->method('handle');
        $logger = $this->service->getLogger('files-disabled', 'freeform-email.log', Logger::DEBUG);
        $logger->debug('Detailed content');
        $logger->error('An error that still triggers configured error notifications');
        self::assertSame([], glob($this->logPath.'/*'));
        self::assertSame([], $this->service->getExistingLogs());
    }

    public function testNoneDoesNotWriteFilesAndKeepsErrorNotificationsIndependent(): void
    {
        $this->settings->loggingStyle = 'none';
        $this->notifications->expects(self::once())->method('handle');
        $this->service->getLogger('none-style', 'freeform-email.log', Logger::DEBUG)->error('A failure');
        self::assertSame([], glob($this->logPath.'/*'));
    }

    public function testActivityStyleDoesNotWriteFilesEvenWithClassicPreferenceEnabled(): void
    {
        $this->settings->loggingStyle = 'activity';
        $this->settings->technicalFileLogging = '1';
        $this->notifications->expects(self::once())->method('handle');
        $logger = $this->service->getLogger('activity-exclusive', 'freeform-email.log', Logger::DEBUG);
        $logger->info('Private detail');
        $logger->error('A failure');
        self::assertSame([], glob($this->logPath.'/*'));
        self::assertSame('1', $this->settings->technicalFileLogging);
    }

    public function testTypedDebugMarkersReachActivityWithoutCapturingOtherDebugRecords(): void
    {
        $this->settings->loggingStyle = 'activity';
        $this->activity->expects(self::exactly(2))->method('recordIntegrationDiagnostic')->with(self::callback(static fn ($reason) => \in_array($reason, [ActivityContext::INTEGRATION_NO_MAPPING, ActivityContext::INTEGRATION_CREATED], true)));
        $this->activity->expects(self::never())->method('record');
        $payload = new class implements \JsonSerializable {
            public function jsonSerialize(): mixed
            {
                throw new \RuntimeException('Private debug payload must not be serialized.');
            }
        };
        $logger = $this->service->getLogger('typed-debug', 'freeform-integrations.log');
        $logger->debug('Private payload', ['response' => $payload]);
        $logger->debug('Private marker text', ['activityReason' => ActivityContext::INTEGRATION_NO_MAPPING]);
        $logger->info('Private record contents', ['response' => $payload, 'activityReason' => ActivityContext::INTEGRATION_CREATED]);
        self::assertSame([], glob($this->logPath.'/*'));
    }

    public function testKnownSubsystemErrorsHaveSpecificSafeDiagnoses(): void
    {
        $this->settings->loggingStyle = 'activity';
        $this->activity->expects(self::once())->method('record')->with('error', null, null, self::callback(static fn ($metadata) => ActivityContext::AI_FAILED === $metadata['reasonCode'] && isset($metadata['diagnostics']['message'])));
        $this->service->getLogger('ai')->error('SECRET provider response');
        self::assertSame([], glob($this->logPath.'/*'));
    }

    #[TestWith(['', ActivityContext::AI_EMPTY_RESPONSE])]
    #[TestWith([" \n\t", ActivityContext::AI_EMPTY_RESPONSE])]
    #[TestWith([null, ActivityContext::AI_FAILED])]
    #[TestWith([null, ActivityContext::INTEGRATION_TIMEOUT, true])]
    #[TestWith(['0', null])]
    public function testSubmissionAiActivityRecordsFailuresWithSubmissionContext(?string $response, ?int $reason, bool $timeout = false): void
    {
        $db = new Connection(['dsn' => 'sqlite::memory:']);
        $db->createCommand('CREATE TABLE freeform_ai_field_failures (submissionId INTEGER, fieldId INTEGER, reasonCode INTEGER, UNIQUE (submissionId, fieldId))')->execute();
        \Craft::$app = new class($db, \Craft::$app->path) {
            public function __construct(private Connection $db, public object $path) {}

            public function getDb(): Connection
            {
                return $this->db;
            }
        };
        $this->settings->loggingStyle = 'activity';
        $this->settings->activityMode = 'detailed';
        $this->settings->errorNotificationRecipients = null;
        $submission = $this->createStub(Submission::class);
        $submission->id = 42;
        $form = $this->createStub(Form::class);
        $form->method('getId')->willReturn(12);
        $form->method('getSubmission')->willReturn($submission);
        $integration = $this->createStub(AiIntegrationInterface::class);
        $integration->method('isEnabled')->willReturn(true);
        $integration->method('processAiRequest')->willReturnCallback(static function () use ($response, $timeout) {
            if ($timeout) {
                throw new ConnectException('Request timed out', new HttpRequest('POST', 'https://example.test'), null, ['errno' => 28]);
            }

            return $response ?? throw new \RuntimeException('Provider request failed');
        });
        $field = $this->createStub(AiField::class);
        $field->method('getId')->willReturn(7);
        $field->method('getIntegration')->willReturn($integration);
        $provider = $this->createStub(IntegrationClientProvider::class);
        $provider->method('getAuthorizedClient')->willReturn(new Client());

        if (null === $reason) {
            $this->activity->expects(self::never())->method('record');
        } else {
            $this->activity->expects(self::once())->method('record')->with(
                'error',
                12,
                42,
                self::callback(static fn ($metadata) => $reason === $metadata['reasonCode'] && !empty($metadata['diagnostics']['message'])),
                false,
            );
        }

        self::assertSame(null === $reason ? $response : null, (new AiService([], $provider))->processAiField($form, $integration, $field));
        self::assertSame(ActivityContext::REASONS[$reason ?? 0][0] ?? null, AiFieldFailures::message(42, 7));
        self::assertNull(AiFieldFailures::message(42, 8));
        AiFieldFailures::save(42, 7, null);
        self::assertNull(AiFieldFailures::message(42, 7));
        $db->close();
    }

    public function testActivityOnlyLoggingNeverSerializesPayloadsOrCreatesTechnicalFiles(): void
    {
        $this->settings->loggingStyle = 'activity';
        $this->settings->technicalFileLogging = '0';
        $this->settings->errorNotificationRecipients = null;
        $this->notifications->expects(self::never())->method('handle');
        $this->activity->expects(self::once())->method('record')->with('email-error', null, null, self::callback(static fn ($metadata) => !str_contains(json_encode($metadata), 'private@example.test') && !str_contains(json_encode($metadata), 'response')));
        $payload = new class implements \JsonSerializable {
            public function jsonSerialize(): mixed
            {
                throw new \RuntimeException('Private payload must never be serialized.');
            }
        };
        $logger = $this->service->getLogger('activity-only', 'freeform-email.log');
        $logger->error('Arbitrary private error message', ['response' => $payload, 'email' => 'private@example.test']);
        self::assertSame([], glob($this->logPath.'/*'));
    }

    public function testTypedMarkersAddOnlyCataloguedContextToActivity(): void
    {
        $this->settings->loggingStyle = 'activity';
        $this->settings->technicalFileLogging = '0';
        $this->settings->errorNotificationRecipients = null;
        $this->activity->expects(self::once())->method('record')->with('warning', 12, null, self::callback(static fn ($metadata) => 11 === $metadata['reasonCode'] && !str_contains(json_encode($metadata), 'private@example.test')));
        $logger = $this->service->getLogger('typed-warning');
        $logger->warning('SECRET warning text', ['activityReason' => 11, 'activityFormId' => 12, 'activitySubmissionId' => 'SECRET', 'recipient' => 'SECRET']);
        self::assertSame([], glob($this->logPath.'/*'));
    }

    public function testSameCategoryCanUseDifferentFilesAndThresholds(): void
    {
        $email = $this->service->getLogger('shared-category', 'freeform-email.log', Logger::INFO);
        $integration = $this->service->getLogger('shared-category', 'freeform-integrations.log', Logger::DEBUG);
        $emailDebug = $this->service->getLogger('shared-category', 'freeform-email.log', Logger::DEBUG);
        $email->debug('Ignored');
        $email->info('Email info', ['test' => true]);
        $integration->debug('Integration debug', ['test' => true]);
        $emailDebug->debug('Email debug', ['test' => true]);

        self::assertSame(['Email info', 'Email debug'], array_map(static fn ($line) => $line->getMessage(), $this->service->getLogReader('freeform-email.log')->getLines(20, readFromEnd: false)));
        self::assertSame('Integration debug', $this->service->getLogReader('freeform-integrations.log')->getLines()[0]->getMessage());
        self::assertSame(0, $this->service->getErrorLogLineCount());
    }

    public function testClassicFilesAndErrorNotificationsReceiveSanitizedTextAndContext(): void
    {
        $this->notifications->expects(self::once())->method('handle')->willReturnCallback(static function (FreeformLogRecord $record) {
            self::assertStringNotContainsString('jane@example.com', $record->message);
            self::assertSame('[redacted]', $record->context['password']);
        });
        $this->service->getLogger('sanitized-classic', 'freeform-email.log', Logger::DEBUG)
            ->error('Rejected jane@example.com using api_key=sk_live_1234567890abcdef', ['password' => 'private-password', 'response_body' => 'private-body'])
        ;
        $contents = file_get_contents($this->logPath.'/freeform.log');
        foreach (['jane@example.com', '1234567890abcdef', 'private-password', 'private-body'] as $private) {
            self::assertStringNotContainsString($private, $contents);
        }
        self::assertStringContainsString('j***@example.com', $contents);
        self::assertStringContainsString('sk_live_****cdef', $contents);
    }

    public function testErrorCountUsesOnlyTheErrorLogAndIncludesEveryErrorSeverity(): void
    {
        $entry = '[2026-10-28T12:00:00.000000+00:00] test.%s: message [] []'."\n";
        file_put_contents($this->logPath.'/freeform.log', implode('', array_map(static fn ($severity) => \sprintf($entry, $severity), ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY', 'WARNING'])));
        file_put_contents($this->logPath.'/freeform-email.log', \sprintf($entry, 'ERROR'));
        file_put_contents($this->logPath.'/freeform-integrations.log', \sprintf($entry, 'ERROR'));

        self::assertSame(4, $this->service->getErrorLogLineCount());
        $this->service->clearLogs('freeform-integrations.log');
        self::assertCount(0, $this->service->getLogReader('freeform-integrations.log'));
        self::assertCount(1, $this->service->getLogReader('freeform-email.log'));
        self::assertSame(4, $this->service->getErrorLogLineCount());
        $this->service->clearLogs();
        self::assertSame(0, $this->service->getErrorLogLineCount());
    }

    #[TestWith(['emails', 'freeform-email.log'])]
    #[TestWith(['integrations', 'freeform-integrations.log'])]
    #[TestWith(['', 'freeform.log'])]
    public function testClearActionRemovesOnlyThePostedLog(string $category, string $expectedFile): void
    {
        $files = ['freeform.log', 'freeform-email.log', 'freeform-integrations.log'];
        foreach ($files as $file) {
            file_put_contents($this->logPath.'/'.$file, 'Existing log entry');
        }

        $request = $this->createMock(Request::class);
        $request->method('getBodyParam')->with('category')->willReturn($category);
        $request->method('getIsConsoleRequest')->willReturn(true);
        $request->method('getIsAjax')->willReturn(false);
        \Craft::$app->request = $request;

        $response = $this->createMock(Response::class);
        $controller = $this->getMockBuilder(LogsController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['requirePostRequest', 'getLoggerService', 'redirectToPostedUrl'])
            ->getMock()
        ;
        $controller->expects(self::once())->method('requirePostRequest');
        $controller->method('getLoggerService')->willReturn($this->service);
        $controller->expects(self::once())->method('redirectToPostedUrl')->willReturn($response);

        self::assertSame($response, $controller->actionClear());
        foreach ($files as $file) {
            self::assertSame($file !== $expectedFile, file_exists($this->logPath.'/'.$file));
        }
    }

    public function testLegacyLinksExistOnlyForNonemptyFilesAndDisappearAfterClearing(): void
    {
        self::assertSame([], $this->service->getExistingLogs());
        file_put_contents($this->logPath.'/freeform.log', '');
        self::assertSame([], $this->service->getExistingLogs());
        file_put_contents($this->logPath.'/freeform-email.log', 'An old entry');
        self::assertSame(['email-log' => 'Emails'], $this->service->getExistingLogs());
        $this->service->clearLogs('freeform-email.log');
        self::assertSame([], $this->service->getExistingLogs());
    }

    public function testActiveClassicNavigationIncludesMissingAndEmptyLogsWithoutCreatingFiles(): void
    {
        $links = ['error-log' => 'Errors', 'integrations-log' => 'Integrations', 'email-log' => 'Emails'];
        self::assertSame($links, $this->service->getLogNavigation(true));
        self::assertSame([], glob($this->logPath.'/*'));
        file_put_contents($this->logPath.'/freeform-email.log', '');
        self::assertSame($links, $this->service->getLogNavigation(true));
        self::assertSame([], $this->service->getLogNavigation());
        self::assertSame(0, $this->service->getLogReader('freeform-integrations.log')->count());
    }
}
