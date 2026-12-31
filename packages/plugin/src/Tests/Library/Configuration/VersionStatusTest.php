<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use CraftCms\Cms\Update\Data\Update;
use CraftCms\Cms\Update\Data\UpdateRelease;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\VersionStatus;

#[CoversClass(VersionStatus::class)]
final class VersionStatusTest extends TestCase
{
    public function testBadgeDistinguishesMissingUpdateDataFromAnEmptyResult(): void
    {
        self::assertSame('unknownUpdates', VersionStatus::releaseStatus('6.0.0-beta.7', new Update(), false)['status']);
        self::assertSame('current', VersionStatus::releaseStatus('6.0.0-beta.7', new Update(), true)['status']);
    }

    public function testOnlyNewerReleasesAreAvailable(): void
    {
        $update = new Update(releases: [
            new UpdateRelease('6.0.0-beta.8'),
            new UpdateRelease('6.0.0-beta.7'),
            new UpdateRelease('5.12.10'),
        ]);

        self::assertSame([
            'version' => '6.0.0-beta.7',
            'available' => '6.0.0-beta.8',
            'status' => 'update',
        ], VersionStatus::releaseStatus('6.0.0-beta.7', $update, true));
        self::assertNull(VersionStatus::releaseStatus('6.0.0-beta.9', $update, true)['available']);
    }
}
