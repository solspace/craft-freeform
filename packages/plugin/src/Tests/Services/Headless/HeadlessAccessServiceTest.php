<?php

namespace Solspace\Freeform\Tests\Services\Headless;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Settings\Implementations\GeneralSettings;
use Solspace\Freeform\Form\Settings\Settings;
use Solspace\Freeform\Models\Settings as PluginSettings;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(HeadlessAccessService::class)]
class HeadlessAccessServiceTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([['exposeManifest' => true, 'allowSubmit' => true], true, true])]
    #[TestWith([['exposeManifest' => true, 'allowSubmit' => false], true, false])]
    #[TestWith([['exposeManifest' => false, 'allowSubmit' => true], false, true])]
    #[TestWith([['exposeManifest' => false, 'allowSubmit' => false], false, false])]
    #[TestWith([['exposeManifest' => true], true, false])]
    #[TestWith([['allowSubmit' => true], false, true])]
    #[TestWith([[], false, false])]
    #[TestWith([['publicAccess' => true], true, true])]
    #[TestWith([['publicAccess' => false], false, false])]
    #[TestWith([['publicAccess' => true, 'exposeManifest' => true, 'allowSubmit' => false], true, true])]
    #[TestWith([['publicAccess' => false, 'exposeManifest' => false, 'allowSubmit' => true], false, false])]
    #[TestWith([['publicAccess' => 'false', 'exposeManifest' => true, 'allowSubmit' => true], false, false])]
    #[TestWith([['publicAccess' => true], false, false, false])]
    public function testFormAccess(array $config, bool $canView, bool $canSubmit, bool $enabled = true): void
    {
        config()->set('craft.freeform.headless', [
            'enabled' => $enabled,
            'forms' => ['contact' => $config],
        ]);

        $form = $this->form(new GeneralSettings());
        $access = $this->access();

        self::assertSame($canView, $access->canExposeManifest($form));
        self::assertSame($canSubmit, $access->canSubmit($form));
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
        $headless = ['forms' => $forms];
        if (null !== $enabled) {
            $headless['enabled'] = $enabled;
        }
        config()->set('craft.freeform.headless', $headless);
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
