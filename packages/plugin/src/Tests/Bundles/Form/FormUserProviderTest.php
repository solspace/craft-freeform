<?php

namespace Solspace\Freeform\Tests\Bundles\Form;

use CraftCms\Cms\User\Elements\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\FormUserProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Types\Regular;

#[CoversClass(FormUserProvider::class)]
#[CoversClass(Form::class)]
class FormUserProviderTest extends TestCase
{
    private mixed $previousApp;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    public function testRepeatedFormOwnersRunOneQueryAcrossForms(): void
    {
        $user = $this->createStub(User::class);
        $calls = 0;
        $this->setSite(1);

        $provider = new FormUserProvider(static function (int $id) use ($user, &$calls): User {
            self::assertSame(1, $id);
            ++$calls;

            return $user;
        });

        for ($i = 0; $i < 40; ++$i) {
            $form = $this->createForm($provider, 1, 1);
            for ($call = 0; $call < 5; ++$call) {
                $this->assertSame($user, $form->getCreatedBy());
                $this->assertSame($user, $form->getUpdatedBy());
            }
        }

        $this->assertSame(1, $calls);
    }

    public function testMissingOwnersAreAlsoQueriedOnlyOnce(): void
    {
        $calls = 0;
        $this->setSite(1);

        $provider = new FormUserProvider(static function (int $id) use (&$calls): ?User {
            self::assertSame(1, $id);
            ++$calls;

            return null;
        });

        foreach ([$this->createForm($provider, 1, 1), $this->createForm($provider, 1, 1)] as $form) {
            $this->assertNull($form->getCreatedBy());
            $this->assertNull($form->getUpdatedBy());
        }

        $this->assertSame(1, $calls);
    }

    public function testUnsetOwnerIdsDoNotQuery(): void
    {
        $calls = 0;
        $this->setSite(1);

        $provider = new FormUserProvider(static function () use (&$calls): ?User {
            ++$calls;

            return null;
        });

        $this->assertNull($provider->getUser(null));
        $this->assertNull($provider->getUser(0));

        $form = $this->createForm($provider, null, null);
        $this->assertNull($form->getCreatedBy());
        $this->assertNull($form->getUpdatedBy());
        $this->assertSame(0, $calls);
    }

    public function testCacheIsScopedToSiteAndProviderInstance(): void
    {
        $user = $this->createStub(User::class);
        $calls = 0;
        $app = $this->setSite(1);

        $provider = new FormUserProvider(static function (int $id) use ($user, &$calls): User {
            self::assertSame(1, $id);
            ++$calls;

            return $user;
        });

        $this->assertSame($user, $provider->getUser(1));
        $app->siteId = 2;
        $this->assertSame($user, $provider->getUser(1));
        $app->siteId = 1;
        $this->assertSame($user, $provider->getUser(1));
        $this->assertSame(2, $calls);

        $nextRequest = new FormUserProvider(static function (int $id) use ($user, &$calls): User {
            self::assertSame(1, $id);
            ++$calls;

            return $user;
        });
        $this->assertSame($user, $nextRequest->getUser(1));
        $this->assertSame(3, $calls);
    }

    public function testDistinctOwnersAreResolvedSeparately(): void
    {
        $createdBy = $this->createStub(User::class);
        $updatedBy = $this->createStub(User::class);
        $queriedIds = [];
        $this->setSite(1);

        $provider = new FormUserProvider(static function (int $id) use ($createdBy, $updatedBy, &$queriedIds): User {
            $queriedIds[] = $id;

            return 1 === $id ? $createdBy : $updatedBy;
        });

        $this->assertSame($createdBy, $provider->getUser(1));
        $this->assertSame($updatedBy, $provider->getUser(2));
        $this->assertSame($createdBy, $provider->getUser(1));
        $this->assertSame($updatedBy, $provider->getUser(2));
        $this->assertSame([1, 2], $queriedIds);
    }

    private function setSite(int $siteId): FormUserProviderAppStub
    {
        return \Craft::$app = new FormUserProviderAppStub($siteId);
    }

    private function createForm(FormUserProvider $provider, ?int $createdBy, ?int $updatedBy): Form
    {
        app()->instance(FormUserProvider::class, $provider);
        $form = (new \ReflectionClass(Regular::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(Form::class, 'createdByUserId'))->setValue($form, $createdBy);
        (new \ReflectionProperty(Form::class, 'updatedByUserId'))->setValue($form, $updatedBy);

        return $form;
    }
}

class FormUserProviderAppStub
{
    public function __construct(public int $siteId = 1) {}

    public function getSites(): self
    {
        return $this;
    }

    public function getCurrentSite(): object
    {
        return (object) ['id' => $this->siteId];
    }
}
