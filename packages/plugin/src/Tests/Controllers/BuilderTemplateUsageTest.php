<?php

namespace Solspace\Freeform\Tests\Controllers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Cp\BuilderTemplateUsage;

#[CoversClass(BuilderTemplateUsage::class)]
final class BuilderTemplateUsageTest extends TestCase
{
    public function testCollectsDirectAndMappedTemplateReferencesOncePerNotification(): void
    {
        self::assertSame([42, 43, 'team.twig'], BuilderTemplateUsage::templateIds([
            'template' => '42',
            'recipientMapping' => [
                ['template' => 42],
                ['template' => 43],
                ['template' => 'team.twig'],
                ['template' => 'team.twig'],
                ['value' => 'default'],
            ],
        ]));
        self::assertSame(['admin.twig'], BuilderTemplateUsage::templateIds(['template' => 'admin.twig']));
    }
}
