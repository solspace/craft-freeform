<?php

namespace Solspace\Freeform\Tests\Controllers;

use craft\db\Connection;
use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\controllers\api\FormsController;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use yii\mutex\Mutex;
use yii\web\ConflictHttpException;
use yii\web\Response;

#[CoversClass(FormsController::class)]
class FormSaveValidationTest extends TestCase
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

    #[TestWith([FormsController::EVENT_UPDATE_FORM, [FormsController::EVENT_UPDATE_FORM]])]
    #[TestWith([FormsController::EVENT_UPSERT_FORM, [FormsController::EVENT_UPDATE_FORM, FormsController::EVENT_UPSERT_FORM]])]
    #[TestWith([null, [FormsController::EVENT_UPDATE_FORM, FormsController::EVENT_UPSERT_FORM, FormsController::EVENT_AFTER_SAVE_FORM]])]
    public function testValidationFailureRollsBackEarlierWrites(?string $errorStage, array $expectedStages): void
    {
        $request = $this->createMock(Request::class);
        $request->method('getIsConsoleRequest')->willReturn(true);
        $request->method('getRawBody')->willReturn('{}');
        $mutex = $this->createMock(Mutex::class);
        $mutex->expects(self::once())->method('acquire')->with('freeform-form-layout-7', 0)->willReturn(true);
        $mutex->expects(self::once())->method('release')->with('freeform-form-layout-7')->willReturn(true);
        $db = new Connection(['dsn' => 'sqlite::memory:']);
        $db->createCommand('CREATE TABLE saved_form (returnUrl TEXT, fieldLabel TEXT)')->execute();
        $db->createCommand("INSERT INTO saved_form VALUES ('/original', 'Original label')")->execute();
        $this->setApp($request, $mutex, $db);

        $controller = (new \ReflectionClass(FormsController::class))->newInstanceWithoutConstructor();
        $controller->request = $request;
        $controller->response = (new \ReflectionClass(Response::class))->newInstanceWithoutConstructor();
        $stages = [];
        $errors = ['general' => ['handle' => ['Handle has already been taken.']]];
        foreach ([FormsController::EVENT_UPDATE_FORM, FormsController::EVENT_UPSERT_FORM, FormsController::EVENT_AFTER_SAVE_FORM] as $stage) {
            $controller->on($stage, static function (PersistFormEvent $event) use ($stage, $errorStage, $errors, &$stages, $db) {
                $stages[] = $stage;
                if (FormsController::EVENT_UPDATE_FORM === $stage) {
                    $db->createCommand("UPDATE saved_form SET returnUrl = '/edited'")->execute();
                } elseif (FormsController::EVENT_UPSERT_FORM === $stage) {
                    self::assertTrue($event->deferContentTableChanges);
                    $db->createCommand("UPDATE saved_form SET fieldLabel = 'Edited label'")->execute();
                } else {
                    self::assertNull($db->getTransaction());
                }
                if ($stage === $errorStage) {
                    $event->addErrorsToResponse('form', $errors);
                }
            });
        }

        $result = (new \ReflectionMethod(FormsController::class, 'post'))->invoke($controller, 7);

        self::assertSame($expectedStages, $stages);
        self::assertSame($errorStage ? 400 : 204, $controller->response->statusCode);
        self::assertSame($errorStage ? ['errors' => ['form' => $errors]] : [], $result);
        self::assertSame(
            $errorStage ? ['/original', 'Original label'] : ['/edited', 'Edited label'],
            array_values($db->createCommand('SELECT returnUrl, fieldLabel FROM saved_form')->queryOne()),
        );
    }

    public function testSaveReportsAConflictWhileTheLayoutIsLocked(): void
    {
        $request = $this->createMock(Request::class);
        $request->method('getIsConsoleRequest')->willReturn(true);
        $request->method('getRawBody')->willReturn('{}');
        $mutex = $this->createMock(Mutex::class);
        $mutex->expects(self::once())->method('acquire')->with('freeform-form-layout-7', 0)->willReturn(false);
        $mutex->expects(self::never())->method('release');
        $this->setApp($request, $mutex);

        $controller = (new \ReflectionClass(FormsController::class))->newInstanceWithoutConstructor();
        $controller->request = $request;
        $controller->on(FormsController::EVENT_UPDATE_FORM, static fn () => self::fail('The save started while the layout was locked.'));

        $this->expectException(ConflictHttpException::class);
        (new \ReflectionMethod(FormsController::class, 'post'))->invoke($controller, 7);
    }

    private function setApp(Request $request, Mutex $mutex, ?Connection $db = null): void
    {
        \Craft::$app = new class($request, $mutex, $db) {
            public function __construct(public Request $request, private Mutex $mutex, private ?Connection $db) {}

            public function getMutex(): Mutex
            {
                return $this->mutex;
            }

            public function getDb(): Connection
            {
                return $this->db ?? throw new \LogicException('The save should not reach the database.');
            }
        };
    }
}
