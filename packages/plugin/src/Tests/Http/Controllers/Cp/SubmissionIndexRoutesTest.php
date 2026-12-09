<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Cp;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Cp\SubmissionsPageController;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversNothing]
class SubmissionIndexRoutesTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith(['submissions', false])]
    #[TestWith(['spam', true])]
    public function testIndexPostsUseTheNativeController(string $path, bool $spam): void
    {
        $router = new Router(app('events'), app());
        app()->instance('router', $router);
        $router->prefix('admin')->group(\dirname(__DIR__, 5).'/routes/cp.php');

        $route = $router->getRoutes()->match(Request::create('/admin/freeform/'.$path, 'POST'));

        self::assertSame(SubmissionsPageController::class.'@index', $route->getActionName());
        self::assertSame($spam, $route->parameter('spam'));
    }
}
