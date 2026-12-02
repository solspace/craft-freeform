<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use CraftCms\Cms\Plugin\PluginSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\FormsSaveController;
use Solspace\Freeform\Http\Controllers\Api\SettingsSaveController;
use Solspace\Freeform\Models\Settings;

#[CoversClass(FormsSaveController::class)]
#[CoversClass(SettingsSaveController::class)]
class SaveControllersTest extends TestCase
{
    public function testFormManageAccessIsGlobalOrNested(): void
    {
        $this->assertTrue(FormsSaveController::isAccessGranted(true, false));
        $this->assertTrue(FormsSaveController::isAccessGranted(false, true));
        $this->assertFalse(FormsSaveController::isAccessGranted(false, false));
    }

    public function testPersistStatusDefaultsToNoContent(): void
    {
        $this->assertSame(204, FormsSaveController::resolveStatus(null));
        $this->assertSame(400, FormsSaveController::resolveStatus(400));
        $this->assertSame(201, FormsSaveController::resolveStatus(201));
    }

    public function testGeneralSettingsDefaults(): void
    {
        $this->requireSettingsModel();

        $defaults = ['settings' => ['processing' => ['ajax' => ['value' => false]], 'general' => ['formattingTemplate' => ['value' => 'x']]], 'other' => 1];

        $result = SettingsSaveController::generalSettings($defaults, []);

        $this->assertTrue($result['defaults']['settings']['processing']['ajax']['value']);
        $this->assertSame('freeform-light', $result['defaults']['settings']['general']['formattingTemplate']['value']);
        $this->assertSame(1, $result['defaults']['other']);
        $this->assertNull($result['pluginName']);
        $this->assertSame('forms', $result['defaultView']);
        $this->assertTrue($result['autoScrollToErrors']);
        $this->assertSame(Settings::SCRIPT_INSERT_LOCATION_FOOTER, $result['scriptInsertLocation']);
    }

    public function testGeneralSettingsFromBody(): void
    {
        $this->requireSettingsModel();

        $result = SettingsSaveController::generalSettings([], [
            'ajaxByDefault' => false,
            'defaultFormattingTemplate' => 'flexbox',
            'name' => 'Forms',
            'defaultView' => 'submissions',
            'autoScroll' => false,
            'jsInsertLocation' => 'header',
        ]);

        $this->assertFalse($result['defaults']['settings']['processing']['ajax']['value']);
        $this->assertSame('flexbox', $result['defaults']['settings']['general']['formattingTemplate']['value']);
        $this->assertSame('Forms', $result['pluginName']);
        $this->assertSame('submissions', $result['defaultView']);
        $this->assertFalse($result['autoScrollToErrors']);
        $this->assertSame('header', $result['scriptInsertLocation']);
    }

    public function testSpamSettings(): void
    {
        $this->assertSame(
            ['spamFolderEnabled' => true, 'spamProtectionBehavior' => null],
            SettingsSaveController::spamSettings([]),
        );
        $this->assertSame(
            ['spamFolderEnabled' => false, 'spamProtectionBehavior' => 'display_errors'],
            SettingsSaveController::spamSettings(['spamFolder' => false, 'spamBehavior' => 'display_errors']),
        );
    }

    public function testReliabilitySettings(): void
    {
        $this->assertSame(
            [
                'errorNotificationRecipients' => null,
                'digestRecipients' => null,
                'digestFrequency' => 0,
                'clientDigestRecipients' => null,
                'clientDigestFrequency' => 0,
                'digestOnlyOnProduction' => false,
            ],
            SettingsSaveController::reliabilitySettings([]),
        );

        $this->assertSame(
            [
                'errorNotificationRecipients' => 'a@x.com',
                'digestRecipients' => 'b@x.com',
                'digestFrequency' => 7,
                'clientDigestRecipients' => 'c@x.com',
                'clientDigestFrequency' => 30,
                'digestOnlyOnProduction' => true,
            ],
            SettingsSaveController::reliabilitySettings([
                'errorRecipients' => 'a@x.com',
                'digestRecipients' => 'b@x.com',
                'digestFrequency' => '7',
                'clientDigestRecipients' => 'c@x.com',
                'clientDigestFrequency' => '30',
                'digestProductionOnly' => true,
            ]),
        );
    }

    private function requireSettingsModel(): void
    {
        // Settings extends the Craft 6 PluginSettings base; absent when only the unit-test vendor is installed.
        if (!class_exists(PluginSettings::class)) {
            $this->markTestSkipped('Craft 6 (CraftCms\Cms) is not installed.');
        }
    }
}
