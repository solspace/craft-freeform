<?php

namespace Solspace\Freeform\Tests\Bundles\Mcp;

use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Site\Sites;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Mcp\Access;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

use function CraftCms\Cms\craftAuth;

#[CoversClass(Access::class)]
class AccessTest extends TestCase
{
    use UsesCraft6Container;

    public function testRechecksEditableSitesForTheAuthenticatedMcpUser(): void
    {
        $site = new Site(['id' => 1, 'handle' => 'allowed', 'uid' => 'allowed-uid']);
        $identity = $this->createStub(User::class);
        $identity->method('can')->willReturnCallback(static fn (string $permission): bool => \in_array(
            $permission,
            ['accessCp', 'accessPlugin-freeform', 'editSite:allowed-uid'],
            true,
        ));
        $request = new class($identity) extends Request {
            public function __construct(private User $identity)
            {
                parent::__construct();
            }

            public function craftUser(): User
            {
                return $this->identity;
            }
        };
        app()->instance(Request::class, $request);
        craftAuth()->setUser($identity);

        $sites = $this->createMock(Sites::class);
        $sites->expects(self::exactly(2))->method('refreshSites');
        $sites->method('getEditableSites')->willReturn(collect([$site]));
        app()->instance(Sites::class, $sites);

        self::assertSame([$site], Access::run('accessPlugin-freeform', static fn () => $sites->getEditableSites()->all()));
        $this->expectException(ToolCallException::class);
        Access::run('editSite:restricted-uid', static fn () => []);
    }
}
