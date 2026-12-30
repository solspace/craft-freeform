<?php

namespace Solspace\Freeform\Tests\Library\FileUploads;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\FileUploads\ClassicUploadQuota;
use yii\caching\ArrayCache;
use yii\caching\CacheInterface;
use yii\mutex\Mutex;
use yii\web\HttpException;

#[CoversClass(ClassicUploadQuota::class)]
class ClassicUploadQuotaTest extends TestCase
{
    public function testCombinedBytesAndCountAreLimitedForEachRequester(): void
    {
        $mutex = $this->createStub(Mutex::class);
        $mutex->method('acquire')->willReturn(true);
        $quota = new ClassicUploadQuota(new ArrayCache(), $mutex);

        self::assertSame(0, $quota->reserve('user-1', 8, 2, 10));
        self::assertGreaterThan(0, $quota->reserve('user-1', 3, 2, 10));
        self::assertSame(0, $quota->reserve('user-1', 2, 2, 10));
        self::assertGreaterThan(0, $quota->reserve('user-1', 0, 2, 10));
        self::assertSame(0, $quota->reserve('user-2', 10, 2, 10));
    }

    public function testExpiredCountersAllowUploadsAgain(): void
    {
        $mutex = $this->createStub(Mutex::class);
        $mutex->method('acquire')->willReturn(true);
        $cache = new ArrayCache();
        $cache->set('freeform-classic-upload-quota-'.hash('sha256', 'user-1'), ['files' => 2, 'bytes' => 10, 'expires' => time() - 1]);

        self::assertSame(0, (new ClassicUploadQuota($cache, $mutex))->reserve('user-1', 1, 2, 10));
    }

    public function testConcurrentCacheUpdateAsksTheUploaderToRetry(): void
    {
        $mutex = $this->createMock(Mutex::class);
        $mutex->method('acquire')->willReturn(false);
        $mutex->expects(self::never())->method('release');
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::never())->method('get');
        $cache->expects(self::never())->method('set');

        self::assertSame(1, (new ClassicUploadQuota($cache, $mutex))->reserve('user-1', 1, 2, 10));
    }

    public function testFailureToRecordQuotaReleasesLockAndRejectsUpload(): void
    {
        $mutex = $this->createMock(Mutex::class);
        $mutex->method('acquire')->willReturn(true);
        $mutex->expects(self::once())->method('release');
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturn(false);
        $cache->method('set')->willReturn(false);

        try {
            (new ClassicUploadQuota($cache, $mutex))->reserve('user-1', 1, 2, 10);
            self::fail('The upload was admitted without recording the quota.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->statusCode);
        }
    }
}
