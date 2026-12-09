<?php

namespace Solspace\Freeform\Tests\Controllers;

use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\OptionsGenerateController;
use Solspace\Freeform\Http\Controllers\Api\Templates\NotificationTemplateToolsController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[CoversClass(OptionsGenerateController::class)]
#[CoversClass(NotificationTemplateToolsController::class)]
#[CoversClass(PermissionHelper::class)]
class BuilderApiSecurityTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([OptionsGenerateController::class, '__invoke', false, 400])]
    #[TestWith([NotificationTemplateToolsController::class, 'preview', false, 400])]
    #[TestWith([NotificationTemplateToolsController::class, 'sendTest', false, 400])]
    #[TestWith([OptionsGenerateController::class, '__invoke', true, 403])]
    #[TestWith([NotificationTemplateToolsController::class, 'preview', true, 403])]
    #[TestWith([NotificationTemplateToolsController::class, 'sendTest', true, 403])]
    public function testActionsRejectInvalidFormsAndUsersWithoutFormPermission(string $class, string $action, bool $validId, int $status): void
    {
        $request = Request::create(
            '/admin/freeform/api/native',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['formId' => $validId ? 42 : [], 'targetEmail' => 'test@example.test'], \JSON_THROW_ON_ERROR),
        );

        $user = $this->createStub(User::class);
        $user->method('can')->willReturnCallback(static fn (string $permission): bool => strtolower(Freeform::PERMISSION_FORMS_ACCESS) === $permission);
        \CraftCms\Cms\craftAuth()->setUser($user);
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();

        try {
            PermissionHelper::asAuthenticatedUser(
                static fn () => $controller->{$action}($request),
                [strtolower(Freeform::PERMISSION_FORMS_MANAGE).':41'],
            );
            self::fail('Expected the request to be rejected before rendering or generating options.');
        } catch (HttpException $exception) {
            self::assertSame($status, $exception->getStatusCode());
        }
    }
}
