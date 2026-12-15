<?php

namespace Solspace\Freeform\Tests\Bundles\Form\SaveForm;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\SaveForm\LoadSavedForm;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveFormsHelper;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Attributes\FormAttributesCollection;
use Solspace\Freeform\Records\SavedFormRecord;
use yii\base\Event;
use yii\base\Security;
use yii\db\Connection;

#[CoversClass(LoadSavedForm::class)]
#[CoversClass(SaveFormsHelper::class)]
class LoadSavedFormTest extends TestCase
{
    private const DRAFT = '{"formId":7,"properties":{"storedValue":"Draft answer"},"attributes":{"method":"get"},"utime":1}';

    private mixed $previousApp;
    private mixed $previousYiiApp;
    private Connection $db;
    private Security $security;
    private LoadSavedForm $loader;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        $this->previousYiiApp = \Yii::$app;
        $this->db = new Connection([
            'dsn' => 'sqlite::memory:',
            'schemaCache' => null,
            'enableSchemaCache' => false,
        ]);
        $this->db->createCommand()->createTable(SavedFormRecord::TABLE, [
            'id' => 'pk',
            'formId' => 'integer',
            'token' => 'string',
            'payload' => 'text',
        ])->execute();
        $this->security = new Security();
        \Craft::$app = \Yii::$app = new class($this->db, $this->security) {
            public function __construct(private Connection $db, public Security $security) {}

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getConfig(): self
            {
                return $this;
            }

            public function getGeneral(): object
            {
                return (object) ['securityKey' => 'test-security-key'];
            }
        };
        $this->loader = new LoadSavedForm();
    }

    protected function tearDown(): void
    {
        Event::off(Form::class, Form::EVENT_REGISTER_CONTEXT, [$this->loader, 'loadSavedForm']);
        Event::off(Form::class, Form::EVENT_AFTER_SUBMIT, [$this->loader, 'handleFinalizeForm']);
        \Craft::$app = $this->previousApp;
        \Yii::$app = $this->previousYiiApp;
        $this->db->close();
    }

    public function testValidDraftLoadsAndCanBeFinalized(): void
    {
        $this->savePayload(self::DRAFT);
        $form = $this->form('draft-key');
        $loaded = 0;
        $handler = static function () use (&$loaded): void {
            ++$loaded;
        };
        Event::on(LoadSavedForm::class, LoadSavedForm::EVENT_FORM_LOADED, $handler);

        try {
            $this->loader->loadSavedForm(new RegisterContextEvent($form));
            $this->loader->loadSavedForm(new RegisterContextEvent($form));
        } finally {
            Event::off(LoadSavedForm::class, LoadSavedForm::EVENT_FORM_LOADED, $handler);
        }

        self::assertSame(1, $loaded);
        self::assertTrue(SaveFormsHelper::isLoaded($form));
        self::assertSame('Draft answer', $form->getProperties()->get('storedValue'));
        self::assertSame('post', $form->getAttributes()->get('method'));

        $this->loader->handleFinalizeForm(new SubmitEvent($form));
        self::assertNull(SavedFormRecord::findOne(1));
    }

    #[TestWith(['wrong-key', self::DRAFT])]
    #[TestWith(['draft-key', null])]
    #[TestWith(['draft-key', '{broken'])]
    #[TestWith(['draft-key', '{"properties":"invalid","attributes":[]}'])]
    public function testInvalidDraftStaysUnloadedAndCannotBeFinalized(string $key, ?string $payload): void
    {
        $this->savePayload($payload);
        $form = $this->form($key);

        $this->loader->loadSavedForm(new RegisterContextEvent($form));
        self::assertFalse(SaveFormsHelper::isLoaded($form));
        self::assertNull($form->getProperties()->get('storedValue'));
        $this->loader->handleFinalizeForm(new SubmitEvent($form));
        self::assertNotNull(SavedFormRecord::findOne(1));

        $form->getProperties()->set(SaveFormsHelper::BAG_KEY_LOADED, true);
        self::assertNull(SaveFormsHelper::getLoadedRecord($form, $key, 'draft-token'));
        $this->loader->handleFinalizeForm(new SubmitEvent($form));
        self::assertNotNull(SavedFormRecord::findOne(1));
    }

    #[TestWith(['https://example.test/apply?folderId=2&session-token=token&key=secret&utm=x%2By#form', 'https://example.test/apply?folderId=2&utm=x%2By#form'])]
    #[TestWith(['https://example.test/apply?%73ession-token=token&%6bey=secret&key[]=other#form', 'https://example.test/apply#form'])]
    #[TestWith(['https://example.test/apply?session-token=token', 'https://example.test/apply'])]
    #[TestWith(['https://example.test/apply?key=category&item=1&item=2', 'https://example.test/apply?key=category&item=1&item=2'])]
    public function testSourceUrlRedaction(string $url, string $expected): void
    {
        self::assertSame($expected, SaveFormsHelper::stripResumeCredentials($url));
    }

    private function form(string $key): Form
    {
        $form = $this->createStub(Form::class);
        $form->method('getId')->willReturn(7);
        $form->method('getProperties')->willReturn(new PropertyBag($form, [
            SaveFormsHelper::BAG_KEY_SAVED_SESSION => ['key' => $key, 'token' => 'draft-token'],
        ]));
        $form->method('getAttributes')->willReturn(new FormAttributesCollection(['method' => 'post']));

        return $form;
    }

    private function savePayload(?string $payload): void
    {
        $encrypted = null === $payload
            ? 'invalid base64!'
            : base64_encode($this->security->encryptByKey($payload, 'draft-keytest-security-key'));
        $this->db->createCommand()->insert(SavedFormRecord::TABLE, [
            'id' => 1,
            'formId' => 7,
            'token' => 'draft-token',
            'payload' => $encrypted,
        ])->execute();
    }
}
