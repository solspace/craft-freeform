<?php

namespace Solspace\Freeform\Tests\Bundles\GraphQL;

use CraftCms\Cms\Gql\GqlTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\AbstractInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\FormInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\FreeformInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\SubmissionInterface;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(AbstractInterface::class)]
class Craft6TypeRegistrationTest extends TestCase
{
    use UsesCraft6Container;

    public function testSoftGqlTypesAcceptFreeformInterfaces(): void
    {
        $types = app(GqlTypes::class);
        $interfaces = [FreeformInterface::class, FormInterface::class, SubmissionInterface::class];
        $types->register(...$interfaces);

        $registered = $types->types()->all();
        foreach ($interfaces as $interface) {
            self::assertContains($interface, $registered);
        }
    }
}
