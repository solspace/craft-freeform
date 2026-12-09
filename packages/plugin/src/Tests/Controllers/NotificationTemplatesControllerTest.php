<?php

namespace Solspace\Freeform\Tests\Controllers;

use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Site\Sites;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Bundles\Notifications\Parsers\HtmlTemplateParser;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsPostedContentProvider;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationTemplateProvider;
use Solspace\Freeform\Http\Controllers\Api\NotificationTemplateGetOneController;
use Solspace\Freeform\Http\Controllers\Api\NotificationTemplatesSaveController;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\JsonSerializableNormalizer;
use Symfony\Component\Serializer\Normalizer\PropertyNormalizer;
use Symfony\Component\Serializer\Serializer;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[CoversClass(NotificationTemplateGetOneController::class)]
#[CoversClass(NotificationTemplatesSaveController::class)]
class NotificationTemplatesControllerTest extends TestCase
{
    use UsesCraft6Container;

    protected function setUp(): void
    {
        $table = SoftSchema::softName(NotificationTemplateRecord::TABLE);
        DB::statement('CREATE TABLE '.$table.' (
            id integer PRIMARY KEY, "formId" integer, "wrapperId" integer, uid text,
            name text, handle text, description text, subject text, "fromName" text, "fromEmail" text,
            "replyToName" text, "replyToEmail" text, cc text, bcc text, "bodyHtml" text, "bodyText" text,
            "autoText" boolean DEFAULT true, "includeAttachments" boolean, "presetAssets" text, "pdfTemplateIds" text,
            "dateCreated" text, "dateUpdated" text
        )');
        DB::table($table)->insert([
            ['id' => 10, 'formId' => null, 'name' => 'Global', 'handle' => 'global', 'uid' => 'uid-global'],
            ['id' => 11, 'formId' => 1, 'name' => 'Club template', 'handle' => 'clubTemplate', 'uid' => 'uid-club'],
            ['id' => 12, 'formId' => 2, 'name' => 'Other club template', 'handle' => 'otherTemplate', 'uid' => 'uid-other'],
        ]);
        $user = $this->createStub(User::class);
        $user->method('can')->willReturnCallback(static fn (string $permission): bool => strtolower(Freeform::PERMISSION_FORMS_ACCESS) === $permission);
        \CraftCms\Cms\craftAuth()->setUser($user);
        $sites = $this->createStub(Sites::class);
        $sites->method('getEditableSites')->willReturn(collect([
            new Site(['id' => 1, 'handle' => 'club']),
            new Site(['id' => 3, 'handle' => 'anotherEditableSite']),
        ]));
        app()->instance(Sites::class, $sites);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testFormManagerCanLoadDefaultsCreateAndEditWithoutGlobalPermissions(bool $manageAll): void
    {
        $permissions = [strtolower(Freeform::PERMISSION_FORMS_MANAGE).($manageAll ? '' : ':1')];
        $this->configureAccess(true, true);
        PermissionHelper::asAuthenticatedUser(function (): void {
            $response = $this->load();
            self::assertSame('Notification', json_decode($response->getContent(), true)['name']);

            $response = $this->save();
            $id = json_decode($response->getContent(), true)['id'];
            self::assertSame(1, (int) NotificationTemplateRecord::findOne($id)->formId);

            $response = $this->load(id: $id);
            self::assertSame('Club update', json_decode($response->getContent(), true)['name']);

            $this->save(['id' => $id, 'name' => 'Revised club update']);
            $record = NotificationTemplateRecord::findOne($id);
            self::assertSame('Revised club update', $record->name);
            self::assertSame(1, (int) $record->formId);
        }, $permissions);
    }

    #[TestWith([10, ['formId' => 1], 404])]
    #[TestWith([12, ['formId' => 1], 404])]
    #[TestWith([12, ['formId' => 2], 403])]
    #[TestWith([11, ['site' => 'otherClub'], 403])]
    #[TestWith([11, ['site' => 'anotherEditableSite'], 404])]
    #[TestWith([11, [], 403, false])]
    #[TestWith([null, ['formId' => 2], 403])]
    #[TestWith([null, ['formId' => null], 400])]
    #[TestWith([null, ['site' => 'otherClub'], 403])]
    #[TestWith([null, [], 403, true, false])]
    public function testUnauthorizedLoadsAndSavesLeaveTemplatesUntouched(?int $id, array $params, int $status, bool $notificationsTab = true, bool $allowCreation = true): void
    {
        PermissionHelper::asAuthenticatedUser(function () use ($id, $params, $status, $notificationsTab, $allowCreation): void {
            foreach ([false, true] as $post) {
                $this->configureAccess($notificationsTab, $allowCreation);

                try {
                    $response = $post ? $this->save(['id' => $id] + $params) : $this->load($params, $id);
                    self::assertSame($status, $response->getStatusCode());
                } catch (HttpException $exception) {
                    self::assertSame($status, $exception->getStatusCode());
                }
            }

            self::assertSame(['Global', 'Club template', 'Other club template'], NotificationTemplateRecord::find()->select('name')->orderBy('id')->column());
        }, [strtolower(Freeform::PERMISSION_FORMS_MANAGE).':1']);
    }

    private function configureAccess(bool $notificationsTab, bool $allowCreation): void
    {
        $settings = $this->createStub(SettingsService::class);
        $model = $this->createStub(Settings::class);
        $model->emailTemplateMethod = Settings::EMAIL_TEMPLATE_METHOD_ALL;
        $model->allowBuilderTemplateCreation = $allowCreation;
        $settings->method('getSettingsModel')->willReturn($model);
        app()->instance(SettingsService::class, $settings);

        $form = $this->createConfiguredStub(Form::class, ['getId' => 1]);
        $forms = $this->createStub(FormsService::class);
        $forms->method('getFormById')->willReturnMap([[1, 'club', null, $form]]);
        app()->instance(FormsService::class, $forms);

        $limitedUsers = $this->createStub(LimitedUserChecker::class);
        $limitedUsers->method('can')->with('notifications.tab')->willReturn($notificationsTab);
        app()->instance(LimitedUserChecker::class, $limitedUsers);
        app()->instance(Serializer::class, new Serializer([new JsonSerializableNormalizer(), new PropertyNormalizer()], [new JsonEncoder()]));
    }

    private function load(array $params = [], ?int $id = null): Response
    {
        $provider = $this->createStub(NotificationTemplateProvider::class);
        $provider->method('getNotificationTemplate')->willReturnCallback(static function (int $templateId): ?NotificationTemplate {
            $record = NotificationTemplateRecord::findOne($templateId);

            return $record ? NotificationTemplate::fromRecord($record) : null;
        });
        $controller = new NotificationTemplateGetOneController($provider, new HtmlTemplateParser());
        $request = Request::create('/admin/freeform/api/native/notifications/templates', 'GET', $params + [
            'formId' => 1, 'site' => 'club',
        ]);

        return null === $id ? $controller->defaults($request) : $controller->show($request, $id);
    }

    private function save(array $params = []): Response
    {
        $controller = new NotificationTemplatesSaveController(new NotificationsPostedContentProvider(new HtmlTemplateParser()));
        $request = Request::create(
            '/admin/freeform/api/native/notifications/templates',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($params + [
                'formId' => 1, 'site' => 'club', 'name' => 'Club update', 'handle' => 'clubUpdate',
                'fromName' => 'Club', 'fromEmail' => 'club@example.test', 'subject' => 'Club news',
                'body' => '<p>Club news</p>', 'autoText' => true,
            ], \JSON_THROW_ON_ERROR),
        );

        return $controller($request);
    }
}
