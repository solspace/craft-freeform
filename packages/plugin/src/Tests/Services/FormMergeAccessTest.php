<?php

namespace Solspace\Freeform\Tests\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Services\FormMergeService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(FormMergeService::class)]
class FormMergeAccessTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([Freeform::EDITION_EXPRESS, true, false])]
    #[TestWith([Freeform::EDITION_LITE, true, false])]
    #[TestWith([Freeform::EDITION_PRO, true, true])]
    #[TestWith([Freeform::EDITION_PRO, false, false])]
    public function testOnlyProUsersWithFieldLayoutAccessCanMerge(string $edition, bool $canEditLayout, bool $expected): void
    {
        $plugin = $this->createStub(Freeform::class);
        $plugin->method('edition')->willReturn(new EditionHelper($edition, [
            Freeform::EDITION_EXPRESS,
            Freeform::EDITION_LITE,
            Freeform::EDITION_PRO,
        ]));
        $limitedUser = $this->createStub(LimitedUserChecker::class);
        $limitedUser->method('can')->willReturn($canEditLayout);

        app()->instance(Freeform::class, $plugin);
        app()->instance(LimitedUserChecker::class, $limitedUser);

        self::assertSame($expected, FormMergeService::canAccess());
    }
}
