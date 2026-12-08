<?php

namespace Solspace\Freeform\Tests\Services;

use craft\helpers\FileHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\Notifications\NotificationFilesService;
use Solspace\Freeform\Services\SettingsService;
use yii\db\TableSchema;

#[CoversClass(NotificationFilesService::class)]
class NotificationFilesServiceTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/freeform-notifications-'.bin2hex(random_bytes(8));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        FileHelper::removeDirectory($this->directory);
    }

    public function testSaveConvertsAndRenamesLegacyTemplates(): void
    {
        $original = 'Résumé confirmation.v2.html';
        file_put_contents($this->directory.'/'.$original, 'Old content');
        $record = $this->record('Résumé confirmation.v2', $original);
        $service = $this->service($this->directory);

        self::assertTrue($service->save($record));
        self::assertSame('Résumé confirmation.v2.twig', $record->filepath);
        self::assertFileDoesNotExist($this->directory.'/'.$original);
        self::assertStringContainsString('<p>Updated notification</p>', file_get_contents($this->directory.'/'.$record->filepath));

        $record->handle = 'new-notification';
        self::assertTrue($service->save($record));
        self::assertSame('new-notification.twig', $record->filepath);
        self::assertFileDoesNotExist($this->directory.'/Résumé confirmation.v2.twig');
        self::assertTrue($service->duplicate($record));
        self::assertFileEquals($this->directory.'/new-notification.twig', $this->directory.'/new-notification-copy.twig');

        $record->bodyHtml = '<p>Updated again</p>';
        self::assertTrue($service->save($record));
        self::assertStringContainsString('<p>Updated again</p>', file_get_contents($this->directory.'/'.$record->filepath));
    }

    public function testNewRecordDoesNotNeedPlaceholderFile(): void
    {
        $record = $this->record('new-notification');

        self::assertTrue($this->service($this->directory)->save($record));
        self::assertSame('new-notification.twig', $record->filepath);
        self::assertFileExists($this->directory.'/'.$record->filepath);
    }

    public function testCaseOnlyRenameKeepsTheNewFile(): void
    {
        file_put_contents($this->directory.'/notice.twig', 'Old content');
        $record = $this->record('Notice', 'notice.twig');

        self::assertTrue($this->service($this->directory)->save($record));
        self::assertSame('Notice.twig', $record->filepath);
        self::assertSame(['.', '..', 'Notice.twig'], scandir($this->directory));
    }

    public function testFailedWriteLeavesOriginalAndCleansUpTemporaryFile(): void
    {
        $original = $this->directory.'/original.twig';
        file_put_contents($original, 'Original content');
        $record = $this->record(str_repeat('a', 1024), 'original.twig');

        self::assertFalse($this->service($this->directory)->save($record));
        self::assertSame('Original content', file_get_contents($original));
        self::assertSame(['.', '..', 'original.twig'], scandir($this->directory));
    }

    public function testExistingTemplateCanBeEditedInAReadOnlyDirectory(): void
    {
        $path = $this->directory.'/notice.twig';
        file_put_contents($path, 'Original content');
        chmod($path, 0640);
        $inode = fileinode($path);
        chmod($this->directory, 0555);

        try {
            self::assertTrue($this->service($this->directory)->save($this->record('notice', 'notice.twig')));
            clearstatcache(true, $path);
            self::assertSame($inode, fileinode($path));
            self::assertSame(0640, fileperms($path) & 0777);
            self::assertStringContainsString('<p>Updated notification</p>', file_get_contents($path));
        } finally {
            chmod($this->directory, 0755);
        }
    }

    public function testConversionOnlyReusesAnIdenticalDestination(): void
    {
        $path = $this->directory.'/existing.twig';
        file_put_contents($path, 'Existing content');
        $service = $this->service($this->directory);

        self::assertFalse($service->save($this->record('existing'), replaceExisting: false));
        self::assertSame('Existing content', file_get_contents($path));
        self::assertTrue($service->save($this->record('new'), replaceExisting: false));
        self::assertTrue($service->save($this->record('new'), replaceExisting: false));
    }

    public function testInvalidDestinationsLeaveOriginalUntouched(): void
    {
        $original = $this->directory.'/original.twig';
        file_put_contents($original, 'Original content');
        mkdir($this->directory.'/reserved.twig');
        $service = $this->service($this->directory);

        foreach (['subdirectory/notification', 'subdirectory\notification', 'reserved', ''] as $handle) {
            $record = $this->record($handle, 'original.twig');
            self::assertFalse($service->save($record));
            self::assertNotEmpty($record->getErrors('handle'));
            self::assertSame('Original content', file_get_contents($original));
        }
    }

    public function testSaveRejectsSymlinkDestination(): void
    {
        $existing = $this->directory.'/existing.twig';
        file_put_contents($existing, 'Existing content');
        if (!@symlink($existing, $this->directory.'/linked.twig')) {
            self::markTestSkipped('Symbolic links are unavailable.');
        }

        self::assertFalse($this->service($this->directory)->save($this->record('linked')));
        self::assertSame('Existing content', file_get_contents($existing));
    }

    public function testSaveRequiresConfiguredDirectory(): void
    {
        $record = $this->record('new-notification');

        self::assertFalse($this->service(null)->save($record));
        self::assertNotEmpty($record->getErrors('handle'));
    }

    private function service(?string $directory): NotificationFilesService
    {
        $settings = $this->createStub(Settings::class);
        $settings->method('getAbsoluteEmailTemplateDirectory')->willReturn($directory);
        $settingsService = $this->createStub(SettingsService::class);
        $settingsService->method('getSettingsModel')->willReturn($settings);
        $service = $this->getMockBuilder(NotificationFilesService::class)
            ->onlyMethods(['getSettingsService'])
            ->getMock()
        ;
        $service->method('getSettingsService')->willReturn($settingsService);

        return $service;
    }

    private function record(string $handle, ?string $filename = null): NotificationTemplateRecord
    {
        $record = new class extends NotificationTemplateRecord {
            public static function getTableSchema(): TableSchema
            {
                return new TableSchema();
            }

            public function attributes(): array
            {
                return ['id', ...$this->safeAttributes()];
            }
        };
        $record->setAttributes([
            'handle' => $handle,
            'name' => 'Notification',
            'subject' => 'Updated notification',
            'fromName' => 'Team',
            'fromEmail' => 'team@example.com',
            'autoText' => true,
            'bodyHtml' => '<p>Updated notification</p>',
        ]);
        $record->filepath = $filename;

        return $record;
    }
}
