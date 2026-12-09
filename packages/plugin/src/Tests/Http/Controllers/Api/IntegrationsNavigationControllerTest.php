<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\IntegrationsNavigationController;

#[CoversClass(IntegrationsNavigationController::class)]
class IntegrationsNavigationControllerTest extends TestCase
{
    public function testSortSectionsFollowsNavigationOrderAndUnknownLast(): void
    {
        $sections = [
            ['handle' => 'custom'],
            ['handle' => 'crm'],
            ['handle' => 'single'],
            ['handle' => 'captchas'],
            ['handle' => 'ai'],
        ];

        $handles = array_column(IntegrationsNavigationController::sortSections($sections), 'handle');

        $this->assertSame(['single', 'captchas', 'crm', 'ai', 'custom'], $handles);
    }
}
