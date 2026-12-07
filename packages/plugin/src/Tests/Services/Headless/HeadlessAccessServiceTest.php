<?php

namespace Solspace\Freeform\Tests\Services\Headless;

use craft\services\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Settings\Implementations\GeneralSettings;
use Solspace\Freeform\Form\Settings\Settings;
use Solspace\Freeform\Models\Settings as PluginSettings;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\SettingsService;

#[CoversClass(HeadlessAccessService::class)]
class HeadlessAccessServiceTest extends TestCase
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

    public function testBuilderSettingDefaultsOffAndEnablesBothOperations(): void
    {
        $this->configure(true);
        $general = new GeneralSettings();
        $form = $this->form($general);
        $access = $this->access();

        self::assertFalse($access->canExposeManifest($form));
        self::assertFalse($access->canSubmit($form));

        $general->allowHeadlessAccess = true;
        self::assertTrue($access->canExposeManifest($form));
        self::assertTrue($access->canSubmit($form));
    }

    public function testConfigEntryOverridesBothOperations(): void
    {
        $this->configure(true, ['contact' => ['exposeManifest' => true]]);
        $general = new GeneralSettings();
        $general->allowHeadlessAccess = true;
        $form = $this->form($general);
        $access = $this->access();

        self::assertTrue($access->canExposeManifest($form));
        self::assertFalse($access->canSubmit($form));

        $this->configure(true, ['contact' => ['exposeManifest' => false, 'allowSubmit' => true]]);
        self::assertFalse($access->canExposeManifest($form));
        self::assertTrue($access->canSubmit($form));

        $this->configure(true, ['contact' => []]);
        self::assertFalse($access->canExposeManifest($form));
        self::assertFalse($access->canSubmit($form));
    }

    public function testMasterSwitchOverridesBuilderAndConfig(): void
    {
        $this->configure(false, ['contact' => ['exposeManifest' => true, 'allowSubmit' => true]]);
        $general = new GeneralSettings();
        $general->allowHeadlessAccess = true;
        $form = $this->form($general);
        $access = $this->access(true);

        self::assertFalse($access->canExposeManifest($form));
        self::assertFalse($access->canSubmit($form));
    }

    public function testSiteSettingDefaultsOffAndAppliesWhenConfigOmitsEnabled(): void
    {
        $this->configure(null, ['contact' => ['exposeManifest' => true]]);
        self::assertFalse($this->access()->isEnabled());
        self::assertTrue($this->access(true)->isEnabled());
    }

    public function testExplicitConfigOverridesSavedSiteSetting(): void
    {
        $this->configure(true);
        self::assertTrue($this->access()->isEnabled());
        self::assertTrue($this->access()->getConfiguredEnabled());

        $this->configure(false);
        self::assertFalse($this->access(true)->isEnabled());
        self::assertFalse($this->access(true)->getConfiguredEnabled());
    }

    public function testEnablingHeadlessWouldExposeAnExistingOptedInForm(): void
    {
        $this->configure(null);
        $general = new GeneralSettings();
        $form = $this->form($general);
        $access = $this->access();

        self::assertFalse($access->hasFormsWithPublicAccess([$form]));

        $general->allowHeadlessAccess = true;
        self::assertFalse($access->isEnabled());
        self::assertTrue($access->hasFormsWithPublicAccess([$form]));
    }

    public function testWarningUsesEffectiveConfigForExistingForms(): void
    {
        $this->configure(null, [
            'missingForm' => ['exposeManifest' => true],
            'contact' => ['exposeManifest' => false, 'allowSubmit' => false],
        ]);
        $general = new GeneralSettings();
        $general->allowHeadlessAccess = true;
        $form = $this->form($general);
        $access = $this->access();

        self::assertFalse($access->hasFormsWithPublicAccess([$form]));

        $general->allowHeadlessAccess = false;
        $this->configure(null, ['contact' => ['allowSubmit' => true]]);
        self::assertTrue($access->hasFormsWithPublicAccess([$form]));

        $this->configure(null, ['contact' => ['exposeManifest' => true]]);
        self::assertTrue($access->hasFormsWithPublicAccess([$form]));
    }

    public function testBuilderGetsTheEffectiveFlagsForEachConfiguredForm(): void
    {
        $this->configure(true, [
            'readOnly' => ['exposeManifest' => true],
            'submitOnly' => ['allowSubmit' => true],
            'disabled' => [],
        ]);

        self::assertSame([
            'readOnly' => ['exposeManifest' => true, 'allowSubmit' => false],
            'submitOnly' => ['exposeManifest' => false, 'allowSubmit' => true],
            'disabled' => ['exposeManifest' => false, 'allowSubmit' => false],
        ], $this->access()->getConfiguredFormAccess());
    }

    private function configure(?bool $enabled, array $forms = []): void
    {
        $config = $this->createStub(Config::class);
        $headless = ['forms' => $forms];
        if (null !== $enabled) {
            $headless['enabled'] = $enabled;
        }
        $config->method('getConfigFromFile')->with('freeform')->willReturn(['headless' => $headless]);
        \Craft::$app = (object) ['config' => $config];
    }

    private function access(bool $enabled = false): HeadlessAccessService
    {
        $model = $this->createStub(PluginSettings::class);
        if ($enabled) {
            $model->headlessEnabled = true;
        }
        $settings = $this->createStub(SettingsService::class);
        $settings->method('getSettingsModel')->willReturn($model);

        return new HeadlessAccessService($settings);
    }

    private function form(GeneralSettings $general): Form
    {
        $settings = $this->createStub(Settings::class);
        $settings->method('getGeneral')->willReturn($general);
        $form = $this->createStub(Form::class);
        $form->method('getSettings')->willReturn($settings);
        $form->method('getHandle')->willReturn('contact');

        return $form;
    }
}
