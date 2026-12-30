<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Fields\FavoritesProvider;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Api\Fields\FieldFavoritesController;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[CoversClass(FieldFavoritesController::class)]
class FieldFavoritesPermissionsTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith(['store', 'layout.favorite'])]
    #[TestWith(['update', 'layout.favoritesManager'])]
    #[TestWith(['destroy', 'layout.favoritesManager'])]
    public function testMutationsRespectTheirLimitedUsersSetting(string $action, string $setting): void
    {
        $limitedUsers = $this->createMock(LimitedUserChecker::class);
        $limitedUsers->expects(self::once())->method('can')->with($setting)->willReturn(false);
        $controller = new FieldFavoritesController(
            $this->createStub(FavoritesProvider::class),
            $this->createStub(PropertyProvider::class),
            $limitedUsers,
        );

        $this->expectException(AccessDeniedHttpException::class);
        PermissionHelper::asAuthenticatedUser(
            static fn () => $controller->{$action}(Request::create('/', 'POST')),
            [Freeform::PERMISSION_FORMS_ACCESS, Freeform::PERMISSION_FORMS_MANAGE],
        );
    }
}
