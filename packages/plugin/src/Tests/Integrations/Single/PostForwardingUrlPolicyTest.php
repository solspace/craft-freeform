<?php

namespace Solspace\Freeform\Tests\Integrations\Single;

use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Persistence\FormPersistence;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingUrlPolicy;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use yii\db\Connection;

#[CoversClass(PostForwardingUrlPolicy::class)]
#[CoversClass(FormIntegrationRecord::class)]
#[CoversClass(IntegrationRecord::class)]
#[CoversMethod(FormPersistence::class, 'validatePostForwardingUrls')]
class PostForwardingUrlPolicyTest extends TestCase
{
    private const DEFAULT_URL = 'https://receiver.example/default';
    private const SAVED_URL = 'https://receiver.example/legacy';
    private const NEW_URL = 'https://receiver.example/updated';

    private Connection $db;
    private mixed $previousCraft;
    private mixed $previousYii;
    private bool $admin = false;

    protected function setUp(): void
    {
        $this->previousCraft = \Craft::$app;
        $this->previousYii = \Yii::$app;
        $this->db = new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null]);
        \Craft::$app = \Yii::$app = new class($this->db, $this->createStub(Request::class), fn (): bool => $this->admin) {
            public function __construct(private Connection $db, public Request $request, private \Closure $isAdmin) {}

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getUser(): self
            {
                return $this;
            }

            public function getIsAdmin(): bool
            {
                return ($this->isAdmin)();
            }

            public function getIsInstalled(): bool
            {
                return false;
            }
        };

        $this->db->createCommand()->createTable(FormRecord::TABLE, [
            'id' => 'pk', FormRecord::ADVANCED_POST_FORWARDING => 'integer',
        ])->execute();
        $this->db->createCommand()->createTable(FormIntegrationRecord::TABLE, [
            'id' => 'pk', 'formId' => 'integer', 'integrationId' => 'integer', 'metadata' => 'text', 'enabled' => 'boolean',
        ])->execute();
        $this->db->createCommand()->createTable(IntegrationRecord::TABLE, [
            'id' => 'pk', 'class' => 'text', 'metadata' => 'text',
        ])->execute();
        $this->db->createCommand()->batchInsert(FormRecord::TABLE, ['id', FormRecord::ADVANCED_POST_FORWARDING], [[1, 5], [2, 5], [3, null]])->execute();
        $this->db->createCommand()->insert(IntegrationRecord::TABLE, [
            'id' => 5, 'class' => PostForwarding::class, 'metadata' => json_encode(['url' => self::DEFAULT_URL]),
        ])->execute();
        $this->db->createCommand()->insert(FormIntegrationRecord::TABLE, [
            'id' => 10, 'formId' => 1, 'integrationId' => 5, 'metadata' => json_encode(['url' => self::SAVED_URL]), 'enabled' => true,
        ])->execute();
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousCraft;
        \Yii::$app = $this->previousYii;
        $this->db->close();
    }

    public function testEditorsCanSaveOtherSettingsOnAdvancedFormsWithoutChangingTheUrl(): void
    {
        $record = FormIntegrationRecord::findOne(10);
        $record->metadata = ['url' => self::SAVED_URL, 'errorTrigger' => 'retry'];

        self::assertTrue($record->save(false));
        self::assertSame(['url' => self::SAVED_URL, 'errorTrigger' => 'retry'], $this->savedMetadata());
    }

    public function testOnlyAdminsCanReplaceOrRemoveAnAdvancedOverride(): void
    {
        $record = FormIntegrationRecord::findOne(10);
        $record->metadata = ['url' => self::NEW_URL];
        self::assertFalse($record->save(false));
        self::assertTrue($record->hasErrors('url'));
        self::assertSame(['url' => self::SAVED_URL], $this->savedMetadata());

        $record = FormIntegrationRecord::findOne(10);
        $record->metadata = [];
        self::assertFalse($record->save(false));
        self::assertSame(['url' => self::SAVED_URL], $this->savedMetadata());

        $this->admin = true;
        $record->metadata = ['url' => self::NEW_URL];
        self::assertTrue($record->save(false));
        self::assertSame(['url' => self::NEW_URL], $this->savedMetadata());
    }

    public function testAnInheritedUrlCanBeKeptAndRestrictedUrlsCanBeChanged(): void
    {
        $record = new FormIntegrationRecord(['formId' => 2, 'integrationId' => 5, 'metadata' => ['url' => self::NEW_URL]]);
        self::assertFalse($record->save(false));

        $record->metadata = ['url' => self::DEFAULT_URL];
        self::assertTrue($record->save(false));

        $record = new FormIntegrationRecord(['formId' => 3, 'integrationId' => 5, 'metadata' => ['url' => self::NEW_URL]]);
        self::assertTrue($record->save(false));
    }

    public function testSharedDefaultCannotChangeWhileAFormHasAdvancedDestinations(): void
    {
        $record = IntegrationRecord::findOne(5);
        $record->metadata = ['url' => self::DEFAULT_URL, 'enabledByDefault' => true];
        self::assertTrue($record->save(false));

        $record->metadata = ['url' => self::NEW_URL];
        self::assertFalse($record->save(false));
        self::assertTrue($record->hasErrors('url'));

        $this->admin = true;
        self::assertTrue($record->save(false));
    }

    #[TestWith(['https://{{ form.handle }}.invalid/receive', 3, true, true])]
    #[TestWith(['https://{{ form.handle }}.invalid/receive', 3, false, false])]
    #[TestWith(['https://{{ form.handle }}.invalid/receive', 1, true, false])]
    #[TestWith(['https://receiver.example/receive/{{ max(1, 2) }}', 3, true, false])]
    #[TestWith(['mailto:qa@example.invalid', 3, true, true])]
    public function testBuilderReportsAnInvalidStandardUrlAlongsideItsField(string $url, int $formId, bool $enabled, bool $invalid): void
    {
        $event = new PersistFormEvent((object) ['integrations' => [(object) [
            'id' => 5, 'enabled' => $enabled, 'values' => (object) ['url' => $url],
        ]]], $formId);
        $persistence = (new \ReflectionClass(FormPersistence::class))->newInstanceWithoutConstructor();
        $form = FormRecord::findOne($formId);

        (new \ReflectionMethod(FormPersistence::class, 'validatePostForwardingUrls'))->invoke(
            $persistence,
            $form,
            $event,
            (int) $form->getAttribute(FormRecord::ADVANCED_POST_FORWARDING)
        );

        self::assertSame($invalid, $event->hasErrors());
        if ($invalid) {
            self::assertSame(['Use a fixed HTTP or HTTPS host. Keep Twig in the path or query string.'], $event->getErrorsFor('integrations')[5]['url']);
        }
    }

    private function savedMetadata(): array
    {
        return json_decode(FormIntegrationRecord::findOne(10)->metadata, true, flags: \JSON_THROW_ON_ERROR);
    }
}
