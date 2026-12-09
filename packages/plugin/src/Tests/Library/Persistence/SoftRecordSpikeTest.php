<?php

namespace Solspace\Freeform\Tests\Library\Persistence;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;
use Solspace\Freeform\Records\LimitedUsersRecord;

/**
 * Pure checks (no DB). Does not autoload SoftLimitedUsersRecord.
 */
#[CoversClass(SoftRecord::class)]
class SoftRecordSpikeTest extends TestCase
{
    public function testRecordBaseExtendsSoftRecordInsteadOfActiveRecord(): void
    {
        self::assertTrue(is_subclass_of(Record::class, SoftRecord::class));
        self::assertTrue(is_subclass_of(LimitedUsersRecord::class, Record::class));
    }

    public function testSoftAvailableIsFalseWhenEloquentOff(): void
    {
        $previousAll = getenv(EloquentFlags::ENV_ALL);
        $previousSibling = getenv('FREEFORM_ELOQUENT_LIMITED_USERS');

        putenv(EloquentFlags::ENV_ALL.'=0');
        putenv('FREEFORM_ELOQUENT_LIMITED_USERS=0');

        try {
            // Must not autoload SoftRecord/SoftLimitedUsersRecord when flags force AR fallback.
            self::assertFalse(LimitedUsersRecord::softAvailable());
        } finally {
            false === $previousAll || null === $previousAll
                ? putenv(EloquentFlags::ENV_ALL)
                : putenv(EloquentFlags::ENV_ALL.'='.$previousAll);
            false === $previousSibling || null === $previousSibling
                ? putenv('FREEFORM_ELOQUENT_LIMITED_USERS')
                : putenv('FREEFORM_ELOQUENT_LIMITED_USERS='.$previousSibling);
        }
    }
}
