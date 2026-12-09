<?php

namespace Solspace\Freeform\Tests\Bundles\Mcp;

use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Sections;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\User\Elements\User;
use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Bundles\Mcp\ChoiceSources;
use Solspace\Freeform\Fields\Properties\Options\Elements\Types\Entries\Entries;
use Solspace\Freeform\Fields\Properties\Options\Predefined\Types\Countries\Countries;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(ChoiceSources::class)]
class ChoiceSourcesTest extends TestCase
{
    use UsesCraft6Container;

    protected function setUp(): void
    {
        $user = $this->createStub(User::class);
        $user->method('can')->willReturnCallback(static fn (string $permission): bool => 'viewEntries:permitted' === $permission);
        \CraftCms\Cms\craftAuth()->setUser($user);
        $sections = $this->createStub(Sections::class);
        $sections->method('getAllSections')->willReturn(collect([
            $this->section(3, 'publicEntries', 'permitted', 2),
            $this->section(4, 'restricted', 'restricted', 2),
            $this->section(5, 'anotherSite', 'permitted', 3),
        ]));
        app()->instance(Sections::class, $sections);
        $this->allowSources(true);
    }

    public function testEntrySourcePersistsAnExplicitSectionAndSite(): void
    {
        self::assertSame([
            'source' => 'elements',
            'typeClass' => Entries::class,
            'properties' => ['sectionId' => 3, 'siteId' => '2'],
        ], ChoiceSources::configuration(['type' => 'entries', 'handle' => 'publicEntries'], new Site(['id' => 2])));
    }

    public function testPredefinedSourcePersistsTheNativeProvider(): void
    {
        self::assertSame([
            'source' => 'predefined',
            'typeClass' => Countries::class,
            'properties' => [],
        ], ChoiceSources::configuration(['type' => 'predefined', 'handle' => 'countries'], new Site(['id' => 2])));
    }

    #[TestWith(['restricted'])]
    #[TestWith(['anotherSite'])]
    public function testEntrySourceMustBeAvailableToTheCraftUserOnTheChosenSite(string $handle): void
    {
        $this->expectException(ToolCallException::class);
        ChoiceSources::configuration(['type' => 'entries', 'handle' => $handle], new Site(['id' => 2]));
    }

    public function testLimitedUserCannotSelectAnOtherwiseAvailablePredefinedSource(): void
    {
        $this->allowSources(false);
        $this->expectException(ToolCallException::class);
        ChoiceSources::configuration(['type' => 'predefined', 'handle' => 'countries'], new Site(['id' => 2]));
    }

    private function section(int $id, string $handle, string $uid, int $siteId): Section
    {
        $section = $this->createStub(Section::class);
        $section->id = $id;
        $section->handle = $handle;
        $section->uid = $uid;
        $section->name = 'Entries';
        $section->method('getSiteSettings')->willReturn([$siteId => (object) ['hasUrls' => true]]);

        return $section;
    }

    private function allowSources(bool $allowed): void
    {
        $checker = $this->createStub(LimitedUserChecker::class);
        $checker->method('can')->willReturn($allowed);
        app()->instance(LimitedUserChecker::class, $checker);
    }
}
