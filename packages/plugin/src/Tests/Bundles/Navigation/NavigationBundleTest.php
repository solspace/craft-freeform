<?php

namespace Solspace\Freeform\Tests\Bundles\Navigation;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Navigation\NavigationBundle;
use Solspace\Freeform\Events\Freeform\RegisterCpSubnavItemsEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\FreeformFeedService;
use Solspace\Freeform\Services\SettingsService;

#[CoversNothing]
class NavigationBundleTest extends TestCase
{
    #[TestWith(['freeform/export', true])]
    #[TestWith(['freeform/export/profiles', true])]
    #[TestWith(['freeform/export/notifications/new', true])]
    #[TestWith(['freeform/export/forms', true])]
    #[TestWith(['freeform/export/merge', true])]
    #[TestWith(['freeform/import/forms', true])]
    #[TestWith(['freeform/import/formie/v3', true])]
    #[TestWith(['freeform/notifications', false])]
    public function testImportExportParentRemainsSelectedAcrossItsPages(string $path, bool $selected): void
    {
        $previousApp = \Craft::$app;
        \Craft::$app = new class($path) {
            public object $request;

            public function __construct(private string $path)
            {
                $this->request = $this->getRequest();
            }

            public function getRequest(): object
            {
                return new class($this->path) {
                    public function __construct(private string $path) {}

                    public function getPathInfo(): string
                    {
                        return $this->path;
                    }

                    public function getFullPath(): string
                    {
                        return 'admin/'.$this->path;
                    }

                    public function getIsConsoleRequest(): bool
                    {
                        return true;
                    }
                };
            }

            public function getUser(): object
            {
                return new class {
                    public function getIsAdmin(): bool
                    {
                        return false;
                    }
                };
            }
        };

        try {
            $settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
            $settings->loggingStyle = 'none';
            $service = $this->createStub(SettingsService::class);
            $service->method('getSettingsModel')->willReturn($settings);
            $service->method('isSpamFolderEnabled')->willReturn(false);
            $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['__get'])->getMock();
            $plugin->method('__get')->with('settings')->willReturn($service);
            $bundle = $this->getMockBuilder(NavigationBundle::class)->disableOriginalConstructor()->onlyMethods(['plugin'])->getMock();
            $bundle->method('plugin')->willReturn($plugin);
            $event = new RegisterCpSubnavItemsEvent([], []);
            PermissionHelper::asAuthenticatedUser(
                static fn () => $bundle->registerNavigationItems($event),
                [strtolower(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS)],
            );
            self::assertSame($selected, $event->getSubnavItems()['export']['sel']);
            self::assertSame('freeform/export', $event->getSubnavItems()['export']['url']);
        } finally {
            \Craft::$app = $previousApp;
        }
    }

    #[TestWith(['all', 6])]
    #[TestWith(['notices', 2])]
    #[TestWith(['errors', 4])]
    #[TestWith(['integrations', 3])]
    #[TestWith(['errors-with-integrations', 7])]
    #[TestWith(['notices-with-integrations', 7])]
    #[TestWith(['', null])]
    public function testPluginBadgeChoicesCountTheConfiguredSources(string $type, ?int $expected): void
    {
        $previousApp = \Craft::$app;
        $previousYiiApp = \Yii::$app;
        $app = new class {
            public array $loadedModules = [];
            public object $request;

            public function __construct()
            {
                $this->request = new class {
                    public function getIsConsoleRequest(): bool
                    {
                        return true;
                    }
                };
            }

            public function getUser(): object
            {
                return new class {
                    public function getIsAdmin(): bool
                    {
                        return false;
                    }
                };
            }
        };
        \Craft::$app = \Yii::$app = $app;

        try {
            $settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
            $settings->badgeType = $type;
            $settings->loggingStyle = 'activity';
            $settings->activityEnabled = '1';

            $feed = $this->createMock(FreeformFeedService::class);
            $feed->expects(\in_array($type, ['all', 'notices'], true) ? self::once() : self::never())
                ->method('getUnreadCount')->willReturn(2)
            ;
            $activity = $this->createMock(ActivityService::class);
            $activity->expects(\in_array($type, ['all', 'errors', 'errors-with-integrations', 'notices-with-integrations'], true) ? self::once() : self::never())
                ->method('getErrorCount')->willReturn(4)
            ;
            $service = $this->createPartialMock(SettingsService::class, ['getSettingsModel']);
            $service->method('getSettingsModel')->willReturn($settings);
            $plugin = $this->createMock(Freeform::class);
            $plugin->method('__get')->willReturnMap([['settings', $service], ['feed', $feed]]);
            $plugin->method('get')->with('activity')->willReturn($activity);
            $app->loadedModules[Freeform::class] = $plugin;

            $bundle = $this->getMockBuilder(NavigationBundle::class)->disableOriginalConstructor()->onlyMethods(['plugin'])->getMock();
            $bundle->method('plugin')->willReturn($plugin);
            $event = new RegisterCpSubnavItemsEvent([], ['integrations' => ['badgeCount' => 3]]);

            PermissionHelper::asAuthenticatedUser(
                static fn () => $bundle->attachBadgeCount($event),
                [strtolower(Freeform::PERMISSION_ACTIVITY_ACCESS)],
            );

            self::assertSame($expected, $event->getNav()['badgeCount'] ?? null);
        } finally {
            \Craft::$app = $previousApp;
            \Yii::$app = $previousYiiApp;
        }
    }

    #[TestWith(['activity', [Freeform::PERMISSION_SETTINGS_ACCESS], true])]
    #[TestWith(['activity', [Freeform::PERMISSION_ACTIVITY_ACCESS], true])]
    #[TestWith(['activity', [], false])]
    #[TestWith(['classic', [Freeform::PERMISSION_SETTINGS_ACCESS], false])]
    #[TestWith(['classic', [Freeform::PERMISSION_ACTIVITY_ACCESS], false])]
    #[TestWith(['none', [Freeform::PERMISSION_SETTINGS_ACCESS], false])]
    #[TestWith(['none', [Freeform::PERMISSION_ACTIVITY_ACCESS], false])]
    #[TestWith(['activity', [Freeform::PERMISSION_ACTIVITY_ACCESS], false, false])]
    #[TestWith(['activity', [Freeform::PERMISSION_ACTIVITY_ACCESS], true, true, 3, 2])]
    #[TestWith(['activity', [Freeform::PERMISSION_SETTINGS_ACCESS], true, true, 0, 2])]
    #[TestWith(['activity', [Freeform::PERMISSION_ACTIVITY_ACCESS], true, true, 3, 0])]
    #[TestWith(['activity', [Freeform::PERMISSION_ACTIVITY_ACCESS], true, true, 3, 2, ''])]
    #[TestWith(['activity', [Freeform::PERMISSION_ACTIVITY_ACCESS], true, true, 3, 2, 'submissions'])]
    public function testActivityNavRequiresActiveRecordingAndPermission(string $style, array $permissions, bool $visible, bool $enabled = true, int $errors = 0, int $warnings = 0, string $badgeType = 'all'): void
    {
        $previousApp = \Craft::$app;
        \Craft::$app = new class {
            public object $request;

            public function __construct()
            {
                $this->request = new class {
                    public function getIsConsoleRequest(): bool
                    {
                        return true;
                    }
                };
            }

            public function getUser(): object
            {
                return new class {
                    public function getIsAdmin(): bool
                    {
                        return false;
                    }
                };
            }
        };

        try {
            $settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
            $settings->loggingStyle = $style;
            $settings->activityEnabled = $enabled ? '1' : '0';
            $settings->badgeType = $badgeType;
            $activity = $this->createMock(ActivityService::class);
            $activity->expects($visible ? self::once() : self::never())->method('getErrorCount')->willReturn($errors);
            $activity->expects($visible ? self::once() : self::never())->method('getOperationalWarningCount')->willReturn($warnings);
            $service = $this->createStub(SettingsService::class);
            $service->method('getSettingsModel')->willReturn($settings);
            $service->method('isSpamFolderEnabled')->willReturn(false);
            $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['__get', 'get'])->getMock();
            $plugin->method('__get')->with('settings')->willReturn($service);
            $plugin->method('get')->with('activity')->willReturn($activity);
            $bundle = $this->getMockBuilder(NavigationBundle::class)->disableOriginalConstructor()->onlyMethods(['plugin'])->getMock();
            $bundle->method('plugin')->willReturn($plugin);
            $event = new RegisterCpSubnavItemsEvent([], []);
            PermissionHelper::asAuthenticatedUser(static fn () => $bundle->registerNavigationItems($event), array_map('strtolower', $permissions));
            self::assertSame($visible, isset($event->getSubnavItems()['activity']));
            if ($visible) {
                self::assertSame('freeform/activity', $event->getSubnavItems()['activity']['url']);
                self::assertSame(($errors + $warnings) ?: null, $event->getSubnavItems()['activity']['badgeCount']);
            }
        } finally {
            \Craft::$app = $previousApp;
        }
    }
}
