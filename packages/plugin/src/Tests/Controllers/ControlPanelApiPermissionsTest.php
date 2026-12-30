<?php

namespace Solspace\Freeform\Tests\Controllers;

use craft\elements\db\ElementQueryInterface;
use craft\web\Request;
use craft\web\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Backup\Controllers\ExportController as BackupExportController;
use Solspace\Freeform\Bundles\Export\SubmissionExportInterface;
use Solspace\Freeform\Bundles\Fields\FavoritesProvider;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\controllers\AbTestsController;
use Solspace\Freeform\controllers\api\AutosuggestController;
use Solspace\Freeform\controllers\api\fields\FavoritesController;
use Solspace\Freeform\controllers\api\fields\GroupsController;
use Solspace\Freeform\controllers\api\forms\LayoutController;
use Solspace\Freeform\controllers\api\integrations\BaseBuilderIntegrationController;
use Solspace\Freeform\controllers\BaseCpApiController;
use Solspace\Freeform\controllers\export\NotificationsController as ExportNotificationsController;
use Solspace\Freeform\controllers\export\ProfilesController;
use Solspace\Freeform\controllers\export\QuickExportController;
use Solspace\Freeform\controllers\SubmissionsController;
use Solspace\Freeform\Elements\Actions\ExportCSVAction;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Integrations\Types\CRM\CRMIntegrationInterface;
use Solspace\Freeform\Models\Pro\ExportProfileModel;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\Pro\ExportNotificationsService;
use Solspace\Freeform\Services\Pro\ExportProfilesService;
use yii\base\Action;
use yii\base\Module;
use yii\caching\ArrayCache;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

#[CoversClass(BaseCpApiController::class)]
#[CoversClass(AbTestsController::class)]
#[CoversClass(BaseBuilderIntegrationController::class)]
#[CoversClass(GroupsController::class)]
#[CoversClass(LayoutController::class)]
#[CoversClass(BackupExportController::class)]
#[CoversClass(ProfilesController::class)]
#[CoversClass(ExportNotificationsController::class)]
#[CoversClass(ExportProfilesService::class)]
#[CoversClass(FavoritesController::class)]
#[CoversClass(QuickExportController::class)]
#[CoversClass(SubmissionsController::class)]
#[CoversClass(ExportCSVAction::class)]
class ControlPanelApiPermissionsTest extends TestCase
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

    public function testSiteRequestIsRejectedBeforeActionRuns(): void
    {
        $request = $this->configureApp(false, ['accessCp', 'accessPlugin-freeform']);
        $controller = (new \ReflectionClass(AutosuggestController::class))->newInstanceWithoutConstructor();
        $controller->request = $request;

        $this->expectException(BadRequestHttpException::class);
        $controller->beforeAction(new Action('env', $controller));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testControlPanelRequiresFreeformSectionAccess(bool $hasFreeformAccess): void
    {
        $permissions = $hasFreeformAccess ? ['accessCp', 'accessPlugin-freeform'] : ['accessCp'];
        $request = $this->configureApp(true, $permissions);
        $controller = (new \ReflectionClass(AutosuggestController::class))->newInstanceWithoutConstructor();
        $controller->request = $request;
        $controller->enableCsrfValidation = false;

        if (!$hasFreeformAccess) {
            $this->expectException(ForbiddenHttpException::class);
        }

        self::assertTrue($controller->beforeAction(new Action('env', $controller)));
    }

    #[TestWith(['list', Freeform::PERMISSION_AB_ACCESS])]
    #[TestWith(['get-one', Freeform::PERMISSION_AB_ACCESS])]
    #[TestWith(['statistics', Freeform::PERMISSION_AB_ACCESS])]
    #[TestWith(['dashboard', Freeform::PERMISSION_AB_ACCESS])]
    #[TestWith(['post', Freeform::PERMISSION_AB_MANAGE])]
    #[TestWith(['delete', Freeform::PERMISSION_AB_MANAGE])]
    public function testAbTestActionAllowsItsRequiredPermission(string $actionId, string $permission): void
    {
        $request = $this->configureApp(true, ['accessCp', 'accessPlugin-freeform', strtolower($permission)]);
        $controller = (new \ReflectionClass(AbTestsController::class))->newInstanceWithoutConstructor();
        $controller->request = $request;
        $controller->enableCsrfValidation = false;

        self::assertTrue($controller->beforeAction(new Action($actionId, $controller)));
    }

    #[TestWith(['dashboard', []])]
    #[TestWith(['post', [Freeform::PERMISSION_AB_ACCESS]])]
    #[TestWith(['delete', [Freeform::PERMISSION_AB_ACCESS]])]
    public function testAbTestActionRejectsInsufficientPermissions(string $actionId, array $permissions): void
    {
        $request = $this->configureApp(true, ['accessCp', 'accessPlugin-freeform', ...array_map('strtolower', $permissions)]);
        $controller = (new \ReflectionClass(AbTestsController::class))->newInstanceWithoutConstructor();
        $controller->request = $request;
        $controller->enableCsrfValidation = false;

        $this->expectException(ForbiddenHttpException::class);
        $controller->beforeAction(new Action($actionId, $controller));
    }

    public function testAbTestActionRequiresControlPanelRequest(): void
    {
        $request = $this->configureApp(false, ['accessCp', 'accessPlugin-freeform', strtolower(Freeform::PERMISSION_AB_ACCESS)]);
        $controller = (new \ReflectionClass(AbTestsController::class))->newInstanceWithoutConstructor();
        $controller->request = $request;

        $this->expectException(BadRequestHttpException::class);
        $controller->beforeAction(new Action('list', $controller));
    }

    #[TestWith([42, true])]
    #[TestWith([84, false])]
    public function testFormLayoutRequiresPermissionForRequestedForm(int $formId, bool $hasFormPermission): void
    {
        $permissions = [
            strtolower(Freeform::PERMISSION_FORMS_ACCESS),
            strtolower(PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_FORMS_MANAGE, 42)),
        ];
        $request = $this->configureApp(true, $permissions);
        $forms = $this->createMock(FormsService::class);
        $forms->expects($hasFormPermission ? self::once() : self::never())->method('getFormById')->willReturn(null);
        $controller = $this->getMockBuilder(LayoutController::class)->disableOriginalConstructor()->onlyMethods(['getFormsService'])->getMock();
        $controller->request = $request;
        $controller->method('getFormsService')->willReturn($forms);

        $this->expectException($hasFormPermission ? NotFoundHttpException::class : ForbiddenHttpException::class);
        PermissionHelper::asAuthenticatedUser(static fn () => $controller->actionGet($formId), $permissions);
    }

    #[TestWith([42, 17, null])]
    #[TestWith([42, 73, NotFoundHttpException::class])]
    #[TestWith([84, 17, ForbiddenHttpException::class])]
    #[TestWith([0, 17, NotFoundHttpException::class])]
    public function testBuilderMappingUsesFormPermission(int $formId, int $integrationId, ?string $exception): void
    {
        $permissions = [
            strtolower(Freeform::PERMISSION_FORMS_ACCESS),
            strtolower(PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_FORMS_MANAGE, 42)),
        ];
        $request = $this->configureApp(true, $permissions);
        $request->method('get')->with('formId')->willReturn((string) $formId);

        $form = $this->createStub(Form::class);
        $forms = $this->createMock(FormsService::class);
        $forms->expects(42 === $formId ? self::once() : self::never())->method('getFormById')->with(42)->willReturn($form);

        $integration = $this->createConfiguredMock(CRMIntegrationInterface::class, ['getId' => 17]);
        $integrations = $this->createMock(IntegrationsService::class);
        $integrations
            ->expects(42 === $formId ? self::once() : self::never())
            ->method('getFirstForForm')
            ->with($form, CRMIntegrationInterface::class, null, self::isInstanceOf(\Closure::class))
            ->willReturnCallback(static fn ($form, $type, $enabled, $filter) => $filter($integration) ? $integration : null)
        ;

        $controller = $this->getMockBuilder(BaseBuilderIntegrationController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getFormsService', 'getIntegrationsService'])
            ->getMock()
        ;
        $controller->request = $request;
        $controller->method('getFormsService')->willReturn($forms);
        $controller->method('getIntegrationsService')->willReturn($integrations);

        if ($exception) {
            $this->expectException($exception);
        }

        $lookup = new \ReflectionMethod(BaseBuilderIntegrationController::class, 'getBuilderIntegration');
        $result = PermissionHelper::asAuthenticatedUser(
            static fn () => $lookup->invoke($controller, $integrationId, CRMIntegrationInterface::class),
            $permissions,
        );

        self::assertSame($integration, $result);
    }

    public function testDelegatedFormEditorCannotChangeGlobalFieldGroups(): void
    {
        $request = $this->configureApp(true, [
            strtolower(Freeform::PERMISSION_FORMS_ACCESS),
            strtolower(PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_FORMS_MANAGE, 42)),
        ]);
        $controller = (new \ReflectionClass(GroupsController::class))->newInstanceWithoutConstructor();
        $controller->request = $request;
        $request->expects(self::never())->method('getBodyParam');

        $this->expectException(ForbiddenHttpException::class);
        (new \ReflectionMethod(GroupsController::class, 'post'))->invoke($controller);
    }

    #[TestWith([QuickExportController::class, 'actionExportDialogue'])]
    #[TestWith([QuickExportController::class, 'actionIndex'])]
    #[TestWith([SubmissionsController::class, 'actionValidateExport'])]
    #[TestWith([SubmissionsController::class, 'actionExport'])]
    public function testReadingSubmissionsDoesNotGrantQuickExport(string $class, string $action): void
    {
        $request = $this->configureApp(true, array_map('strtolower', [
            'accessCp',
            'accessPlugin-freeform',
            Freeform::PERMISSION_SUBMISSIONS_ACCESS,
            Freeform::PERMISSION_SUBMISSIONS_READ,
        ]));
        $request->expects(self::never())->method('post');
        $request->expects(self::never())->method('getParam');
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $controller->request = $request;

        $this->expectException(ForbiddenHttpException::class);
        $controller->{$action}();
    }

    public function testSelectedCsvElementActionRequiresQuickExportPermission(): void
    {
        $this->configureApp(true, ['accessCp', 'accessPlugin-freeform', strtolower(Freeform::PERMISSION_SUBMISSIONS_READ)]);

        $this->expectException(ForbiddenHttpException::class);
        (new ExportCSVAction())->performAction($this->createStub(ElementQueryInterface::class));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testProfileDownloadRequiresReadAccessToItsForm(bool $canRead): void
    {
        $request = $this->configureApp(true, [strtolower(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS)]);
        $request->method('post')->willReturnMap([['profileId', null, 7], ['type', null, 'csv']]);
        $form = $this->createStub(Form::class);
        $profile = $this->createPartialMock(ExportProfileModel::class, ['getForm']);
        $profile->formId = 42;
        $profile->method('getForm')->willReturn($form);
        $service = $this->createMock(ExportProfilesService::class);
        $service->method('getProfileById')->with(7)->willReturn($profile);
        $guard = $service->expects(self::once())->method('requireReadableForm')->with(42, true);
        if (!$canRead) {
            $guard->willThrowException(new ForbiddenHttpException());
        }
        $exporter = $this->createStub(SubmissionExportInterface::class);
        $service->expects($canRead ? self::once() : self::never())
            ->method('createProfileExporter')->with('csv', $profile)->willReturn($exporter)
        ;
        $service->expects($canRead ? self::once() : self::never())->method('export')->with($exporter, $form);
        $controller = $this->getMockBuilder(ProfilesController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getExportProfileService'])
            ->getMock()
        ;
        $controller->request = $request;
        $controller->method('getExportProfileService')->willReturn($service);

        if (!$canRead) {
            $this->expectException(ForbiddenHttpException::class);
        }

        $controller->actionExport();
    }

    #[TestWith(['actionEdit'])]
    #[TestWith(['actionSave'])]
    #[TestWith(['actionDelete'])]
    public function testProfileManagementRejectsProfilesForOtherForms(string $action): void
    {
        $request = $this->configureApp(true, [strtolower(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE)]);
        $request->method('post')->willReturnMap([[null, null, []], ['profileId', null, 7]]);
        $request->method('getRequiredBodyParam')->willReturnMap([['id', 7], ['formId', 12]]);
        $profile = new ExportProfileModel(['id' => 7, 'formId' => 42]);
        $service = $this->createPartialMock(ExportProfilesService::class, ['getProfileById', 'getReadableFormIds', 'save', 'deleteById']);
        $service->method('getProfileById')->with(7)->willReturn($profile);
        $service->method('getReadableFormIds')->willReturn([12]);
        $service->expects(self::never())->method('save');
        $service->expects(self::never())->method('deleteById');
        $forms = $this->createStub(FormsService::class);
        $forms->method('getFormById')->with(12)->willReturn($this->createStub(Form::class));
        $controller = $this->createPartialMock(ProfilesController::class, ['getFormsService', 'getExportProfileService']);
        $controller->method('getFormsService')->willReturn($forms);
        $controller->method('getExportProfileService')->willReturn($service);
        $controller->request = $request;

        $this->expectException(ForbiddenHttpException::class);
        'actionEdit' === $action ? $controller->actionEdit(7) : $controller->{$action}();
    }

    #[TestWith(['actionEdit'])]
    #[TestWith(['actionSave'])]
    #[TestWith(['actionDelete'])]
    public function testExportNotificationManagementRejectsExistingSchedulesForOtherForms(string $action): void
    {
        $request = $this->configureApp(true, [strtolower(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE)]);
        $request->method('post')->willReturnMap([[null, null, []], ['notificationId', null, 7]]);
        $request->method('getRequiredBodyParam')->with('id')->willReturn(7);
        $profile = new ExportProfileModel(['id' => 7, 'formId' => 42]);
        $record = $this->createStub(ExportNotificationRecord::class);
        $record->method('getProfile')->willReturn($profile);
        $notifications = $this->createMock(ExportNotificationsService::class);
        $notifications->expects(self::once())->method('getById')->with(7, 'actionSave' === $action)->willReturn($record);
        $notifications->expects(self::never())->method('save');
        $notifications->expects(self::never())->method('deleteById');
        $profiles = $this->createPartialMock(ExportProfilesService::class, ['getReadableFormIds']);
        $profiles->method('getReadableFormIds')->willReturn([12]);
        $controller = $this->createPartialMock(ExportNotificationsController::class, ['getExportNotificationsService', 'getExportProfileService']);
        $controller->method('getExportNotificationsService')->willReturn($notifications);
        $controller->method('getExportProfileService')->willReturn($profiles);
        $controller->request = $request;

        $this->expectException(ForbiddenHttpException::class);
        'actionEdit' === $action ? $controller->actionEdit(7) : $controller->{$action}();
    }

    #[TestWith([[]])]
    #[TestWith([['recipients' => ['qa@example.test']]])]
    public function testExportNotificationSaveRejectsMissingOrNonTextRecipients(array $post): void
    {
        $request = $this->configureApp(true, [strtolower(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE)]);
        $request->method('post')->willReturnMap([[null, null, $post], ['notificationId', null, 7]]);
        $profile = new ExportProfileModel(['id' => 7, 'formId' => 42]);
        $record = $this->createStub(ExportNotificationRecord::class);
        $record->method('getProfile')->willReturn($profile);
        $notifications = $this->createMock(ExportNotificationsService::class);
        $notifications->expects(self::once())->method('getById')->with(7, true)->willReturn($record);
        $notifications->expects(self::never())->method('save');
        $profiles = $this->createPartialMock(ExportProfilesService::class, ['getReadableFormIds']);
        $profiles->method('getReadableFormIds')->willReturn([42]);
        $controller = $this->createPartialMock(ExportNotificationsController::class, ['getExportNotificationsService', 'getExportProfileService']);
        $controller->method('getExportNotificationsService')->willReturn($notifications);
        $controller->method('getExportProfileService')->willReturn($profiles);
        $controller->request = $request;

        $this->expectException(BadRequestHttpException::class);
        $controller->actionSave();
    }

    #[TestWith(['actionIndex', 'layout.favorite'])]
    #[TestWith(['actionUpdate', 'layout.favoritesManager'])]
    #[TestWith(['actionDelete', 'layout.favoritesManager'])]
    public function testRestrictedFormEditorsCannotChangeSharedFavorites(string $action, string $setting): void
    {
        $request = $this->configureApp(true, [strtolower(Freeform::PERMISSION_FORMS_ACCESS)]);
        $request->method('__get')->with('method')->willReturn('POST');
        $request->expects(self::never())->method('post');
        $limitedUser = $this->createMock(LimitedUserChecker::class);
        $limitedUser->expects(self::once())->method('can')->with($setting)->willReturn(false);
        $controller = $this->getMockBuilder(FavoritesController::class)->setConstructorArgs([
            'favorites',
            $this->createStub(Module::class),
            ['request' => $request],
            $this->createStub(FavoritesProvider::class),
            $this->createStub(PropertyProvider::class),
            $limitedUser,
        ])->onlyMethods(['init'])->getMock();

        $this->expectException(ForbiddenHttpException::class);
        $controller->{$action}();
    }

    #[TestWith(['freeform', false])]
    #[TestWith(['export-init', false])]
    #[TestWith(['export', false])]
    #[TestWith(['download', false])]
    #[TestWith(['download', true])]
    public function testDataExportRequiresUtilityPermission(string $action, bool $canExport): void
    {
        $permissions = ['accessCp', 'accessPlugin-freeform', strtolower(Freeform::PERMISSION_FORMS_ACCESS)];
        if ($canExport) {
            $permissions[] = strtolower(Freeform::PERMISSION_DATA_EXPORT);
        }
        $request = $this->configureApp(true, $permissions);
        $controller = (new \ReflectionClass(BackupExportController::class))->newInstanceWithoutConstructor();
        $controller->request = $request;
        $controller->enableCsrfValidation = false;

        if (!$canExport) {
            $this->expectException(ForbiddenHttpException::class);
        }

        self::assertTrue($controller->beforeAction(new Action($action, $controller)));
    }

    #[TestWith([17])]
    #[TestWith([18])]
    public function testDataExportDownloadTokenIsBoundToTheUser(int $ownerId): void
    {
        $request = $this->configureApp(true, []);
        $request->method('get')->with('server-token')->willReturn('qa-token');
        $file = tempnam(sys_get_temp_dir(), 'freeform-export-test-');
        self::assertNotFalse($file);
        \Craft::$app->cache->set('freeform-export-file-'.$ownerId.'-qa-token', $file);
        $controller = $this->getMockBuilder(BackupExportController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['asFile'])
            ->getMock()
        ;
        $controller->request = $request;
        $response = new Response(['charset' => 'UTF-8']);
        $controller->expects(17 === $ownerId ? self::once() : self::never())
            ->method('asFile')->with($file, 'export.zip')->willReturn($response)
        ;

        if (17 !== $ownerId) {
            $this->expectException(NotFoundHttpException::class);
        }

        try {
            self::assertSame($response, $controller->actionDownload());
        } finally {
            unlink($file);
        }
    }

    private function configureApp(bool $isCp, array $permissions): Request
    {
        $request = $this->createConfiguredMock(Request::class, ['getIsCpRequest' => $isCp, 'getIsConsoleRequest' => false, 'getIsPost' => true]);
        $user = $this->createConfiguredMock(User::class, ['getIsAdmin' => false, 'getId' => 17]);
        $user->method('checkPermission')->willReturnCallback(static fn (string $permission) => \in_array($permission, $permissions, true));
        \Craft::$app = new class($request, $user) {
            public ArrayCache $cache;

            public function __construct(public Request $request, private User $user)
            {
                $this->cache = new ArrayCache();
            }

            public function getUser(): User
            {
                return $this->user;
            }

            public function getDb(): object
            {
                return new class {
                    public function transaction(callable $callback): mixed
                    {
                        return $callback();
                    }
                };
            }

            public function getIsLive(): bool
            {
                return true;
            }
        };

        return $request;
    }
}
