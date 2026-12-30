<?php

namespace Solspace\Freeform\Tests\Library\Templates;

use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Persistence\FormTwigEditing;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Services\SettingsService;
use yii\web\ForbiddenHttpException;

#[CoversClass(AdvancedTwig::class)]
class AdvancedTwigTest extends TestCase
{
    private mixed $previousApp;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        \Craft::$app = new class {
            public bool $admin = false;
            public string $language = 'en-US';

            public function getUser(): self
            {
                return $this;
            }

            public function getIsAdmin(): bool
            {
                return $this->admin;
            }

            public function getI18n(): self
            {
                return $this;
            }

            public function translate(string $category, string $message): string
            {
                return $message;
            }
        };
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    #[TestWith([false, false, false])]
    #[TestWith([false, true, true])]
    #[TestWith([true, false, true])]
    public function testSourceEditingRequiresAdministratorOrDelegation(bool $admin, bool $delegate, bool $allowed): void
    {
        \Craft::$app->admin = $admin;
        $settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
        self::assertFalse($settings->allowDelegatedAdvancedTwigEditing);
        $settings->allowDelegatedAdvancedTwigEditing = $delegate;

        self::assertSame($allowed, AdvancedTwig::canEditSource($settings));
    }

    public function testOnlyAnAdministratorCanEnableAnItemsAdvancedTwig(): void
    {
        $request = $this->createStub(Request::class);
        $request->method('getIsCpRequest')->willReturn(true);

        $this->expectException(ForbiddenHttpException::class);
        AdvancedTwig::requestedChange($request, ['advancedTwig' => true]);
    }

    #[TestWith([false, false, '/thanks/{{ form.handle }}', false])]
    #[TestWith([false, false, '/next/{{ form.handle }}', true])]
    #[TestWith([false, true, '/next/{{ form.handle }}', false])]
    #[TestWith([true, false, '/next/{{ form.handle }}', false])]
    public function testUpgradedReturnUrlCanKeepRenderingWhileEditsAreGated(bool $admin, bool $delegate, string $url, bool $blocked): void
    {
        \Craft::$app->admin = $admin;
        $settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
        $settings->allowDelegatedAdvancedTwigEditing = $delegate;
        $settingsService = $this->createStub(SettingsService::class);
        $settingsService->method('getSettingsModel')->willReturn($settings);
        $plugin = (new \ReflectionClass(Freeform::class))->newInstanceWithoutConstructor();
        $plugin->set('settings', $settingsService);

        $form = $this->getMockBuilder(FormRecord::class)->disableOriginalConstructor()
            ->onlyMethods(['getIsNewRecord', 'getStoredReturnUrl', 'getAttribute', '__get'])
            ->getMock()
        ;
        $form->method('getIsNewRecord')->willReturn(false);
        $form->method('getStoredReturnUrl')->willReturn('/thanks/{{ form.handle }}');
        $form->method('__get')->willReturnMap([['allowAdvancedReturnUrlTwig', true]]);
        $payload = (object) ['form' => (object) ['settings' => (object) ['behavior' => (object) ['returnUrl' => $url]]]];
        $event = new PersistFormEvent($payload, 1);
        $previousYiiApp = \Yii::$app;
        \Yii::$app = (object) ['loadedModules' => []];

        try {
            Freeform::setInstance($plugin);
            FormTwigEditing::validate($form, $event);
            self::assertSame($blocked, $event->hasErrors());
        } finally {
            \Yii::$app = $previousYiiApp;
        }
    }
}
