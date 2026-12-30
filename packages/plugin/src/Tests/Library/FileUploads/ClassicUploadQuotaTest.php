<?php

namespace Solspace\Freeform\Tests\Library\FileUploads;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\FileUploads\ClassicUploadQuota;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(ClassicUploadQuota::class)]
class ClassicUploadQuotaTest extends TestCase
{
    use UsesCraft6Container;

    public function testLimitsAreSharedAcrossUploadsForTheSameRequester(): void
    {
        app()->instance('cache', new Repository(new ArrayStore()));
        $quota = new ClassicUploadQuota();

        self::assertNull($quota->reserve('user-1', 4, 2, 10));
        self::assertGreaterThan(0, $quota->reserve('user-1', 7, 2, 10));
        self::assertNull($quota->reserve('user-1', 6, 2, 10));
        self::assertGreaterThan(0, $quota->reserve('user-1', 1, 2, 10));
        self::assertNull($quota->reserve('user-2', 10, 2, 10));
    }
}
