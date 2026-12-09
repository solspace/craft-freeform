<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Cp;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Cp\FormsPageController;
use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;
use Solspace\Freeform\Http\Controllers\Cp\NotificationsPageController;
use Solspace\Freeform\Http\Controllers\Cp\SettingsPageController;
use Solspace\Freeform\Http\Controllers\Cp\StatusesPageController;
use Solspace\Freeform\Library\Cp\AppShellContext;
use Solspace\Freeform\Library\Cp\NotificationEditPageContext;
use Solspace\Freeform\Library\Cp\SettingsPageContext;
use Solspace\Freeform\Library\DataObjects\Diagnostics\DiagnosticItem;
use Solspace\Freeform\Library\Diagnostics\DiagnosticsPageContext;
use Solspace\Freeform\Models\Settings;

/**
 * Pure helpers of the native CP HTML pages. The rendering itself
 * needs a Craft 6 site + CP session.
 */
#[CoversClass(StatusesPageController::class)]
#[CoversClass(FormsPageController::class)]
#[CoversClass(SettingsPageController::class)]
#[CoversClass(SettingsPageContext::class)]
#[CoversClass(AppShellContext::class)]
#[CoversClass(NativeCpRoutes::class)]
#[CoversClass(NotificationsPageController::class)]
#[CoversClass(NotificationEditPageContext::class)]
#[CoversClass(DiagnosticsPageContext::class)]
class CpPagesTest extends TestCase
{
    public function testStatusIdIsAPositiveIntOrNull(): void
    {
        self::assertSame(5, StatusesPageController::statusId('5'));
        self::assertSame(5, StatusesPageController::statusId(5));
        self::assertNull(StatusesPageController::statusId('0'));
        self::assertNull(StatusesPageController::statusId(''));
        self::assertNull(StatusesPageController::statusId(null));
        self::assertNull(StatusesPageController::statusId(['5']));
        self::assertNull(StatusesPageController::statusId('-3'));
    }

    public function testReorderIdListIsDecodedAndSanitised(): void
    {
        self::assertSame([3, 1, 2], StatusesPageController::idList('[3,"1",2]'));
        self::assertSame([4], StatusesPageController::idList([4, 0, -1, 'x', ['n']]));
        self::assertSame([], StatusesPageController::idList('not json'));
        self::assertSame([], StatusesPageController::idList('{"a":1}'), 'objects are not id lists');
        self::assertSame([], StatusesPageController::idList(null));
    }

    public function testTheLastStatusCannotBeDeleted(): void
    {
        self::assertFalse(StatusesPageController::canDelete(0));
        self::assertFalse(StatusesPageController::canDelete(1));
        self::assertTrue(StatusesPageController::canDelete(2));
    }

    public function testFormIdIsANonNegativeInt(): void
    {
        self::assertSame(7, FormsPageController::formId('7'));
        self::assertSame(0, FormsPageController::formId(null));
        self::assertSame(0, FormsPageController::formId('-4'));
        self::assertSame(0, FormsPageController::formId(['7']));
    }

    public function testNativeSettingsSectionsAreRegistered(): void
    {
        self::assertEqualsCanonicalizing(
            [
                'general',
                'form-behavior',
                'form-builder',
                'external-integrations',
                'content-integrations',
                'notices-and-alerts',
                'submission-replies',
                'template-manager',
                'spam',
                'queue-processing',
            ],
            SettingsPageContext::SECTIONS,
        );

        self::assertTrue(SettingsPageController::isKnownSection('general'));
        self::assertFalse(SettingsPageController::isKnownSection('statuses'));
        self::assertFalse(SettingsPageController::isKnownSection('../general'));
    }

    public function testSettingsTemplateNamesAndRedirects(): void
    {
        self::assertSame('freeform/settings/', SettingsPageContext::template(null));
        self::assertSame('freeform/settings/_general', SettingsPageContext::template('general'));
        self::assertSame('freeform/settings/_content-integrations', SettingsPageContext::template('content-integrations'));

        self::assertSame('freeform/settings/content-integrations', SettingsPageContext::redirectTarget('external-integrations'));
        self::assertNull(SettingsPageContext::redirectTarget('general'));
        self::assertNull(SettingsPageContext::redirectTarget(null));
    }

    public function testSelectedSubnavItemFollowsTheFirstFreeformSegment(): void
    {
        self::assertSame('forms', AppShellContext::selectedSubnavItem(null));
        self::assertSame('forms', AppShellContext::selectedSubnavItem('forms'));
        self::assertSame('settings', AppShellContext::selectedSubnavItem('settings'));
        self::assertSame('integrations', AppShellContext::selectedSubnavItem('integrations'));
        self::assertSame('ab-tests', AppShellContext::selectedSubnavItem('ab-tests'));
        self::assertSame('export', AppShellContext::selectedSubnavItem('import'));
        self::assertSame('export', AppShellContext::selectedSubnavItem('export'));
    }

    public function testClientTranslationKeysComeFromTheStaticTranslationFile(): void
    {
        $keys = AppShellContext::translationKeys();

        self::assertNotEmpty($keys);
        self::assertContainsOnly('string', $keys);
    }

    public function testFormsCatchAllDoesNotSwallowYiiFormActions(): void
    {
        $pattern = '/'.NativeCpRoutes::FORMS_PATH_PATTERN.'/';

        foreach (['1', 'new', '12/fields', 'duplicates', 'deleted'] as $path) {
            self::assertSame(1, preg_match($pattern, $path), $path);
        }

        foreach (['duplicate', 'delete', 'reset-spam-counter'] as $path) {
            self::assertSame(0, preg_match($pattern, $path), $path);
        }
    }

    public function testNativeCpFlagIsOnByDefaultAndParsesBooleans(): void
    {
        $previous = getenv(NativeCpRoutes::ENV_FLAG);

        try {
            putenv(NativeCpRoutes::ENV_FLAG);
            unset($_ENV[NativeCpRoutes::ENV_FLAG], $_SERVER[NativeCpRoutes::ENV_FLAG]);
            self::assertTrue(NativeCpRoutes::isEnabled());

            putenv(NativeCpRoutes::ENV_FLAG.'=1');
            self::assertTrue(NativeCpRoutes::isEnabled());

            putenv(NativeCpRoutes::ENV_FLAG.'=0');
            self::assertFalse(NativeCpRoutes::isEnabled());
        } finally {
            if (false === $previous) {
                putenv(NativeCpRoutes::ENV_FLAG);
            } else {
                putenv(NativeCpRoutes::ENV_FLAG.'='.$previous);
            }
        }
    }

    public function testBannersAreCollectedRecursively(): void
    {
        $a = $this->item(['w1'], ['s1'], []);
        $b = $this->item([], [], ['n1']);
        $c = $this->item(['w2'], [], ['n2']);

        [$warnings, $suggestions, $notices] = DiagnosticsPageContext::compileBanners(['x' => $a, 'group' => ['y' => $b, 'z' => $c]]);

        self::assertSame(['w1', 'w2'], $warnings);
        self::assertSame(['s1'], $suggestions);
        self::assertSame(['n1', 'n2'], $notices);
    }

    public function testReportTextStripsMarkupAndEntities(): void
    {
        self::assertSame('PHP 8.5 & more', DiagnosticsPageContext::reportText(' <b>PHP</b> 8.5 &amp; more '));
    }

    public function testNotificationsLandOnTheConfiguredTemplateType(): void
    {
        self::assertSame(
            'freeform/notifications/wrappers',
            NotificationsPageController::navigationTarget(Settings::EMAIL_TEMPLATE_METHOD_FORM, Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE),
        );
        self::assertSame(
            'freeform/notifications/database',
            NotificationsPageController::navigationTarget('other', Settings::EMAIL_TEMPLATE_STORAGE_TYPE_DATABASE),
        );
        self::assertSame(
            'freeform/notifications/files',
            NotificationsPageController::navigationTarget('other', 'files'),
        );
    }

    public function testPresetAssetsFieldIsHiddenForFileTemplatesWithTwigValues(): void
    {
        self::assertTrue(NotificationEditPageContext::showPresetAssets(false, '{{ twig }}'));
        self::assertFalse(NotificationEditPageContext::showPresetAssets(true, '{{ twig }}'));
        self::assertFalse(NotificationEditPageContext::showPresetAssets(true, null));
        self::assertTrue(NotificationEditPageContext::showPresetAssets(true, []));
        self::assertTrue(NotificationEditPageContext::showPresetAssets(true, ['1', 2]));
        self::assertFalse(NotificationEditPageContext::showPresetAssets(true, ['{{ a }}']));
    }

    public function testNotificationFileRouteDoesNotSwallowYiiActions(): void
    {
        $pattern = '#'.NativeCpRoutes::NOTIFICATION_FILE_PATTERN.'#';

        foreach (['new', 'save', 'delete', 'duplicate'] as $action) {
            self::assertSame(0, preg_match($pattern, $action), $action);
        }

        self::assertSame(1, preg_match($pattern, 'my-template.twig'));
        self::assertSame(1, preg_match($pattern, 'newsletter'));
        self::assertSame(0, preg_match($pattern, 'a/b'));
    }

    public function testSubmissionsHandleDoesNotSwallowMutations(): void
    {
        $pattern = '#'.NativeCpRoutes::SUBMISSIONS_HANDLE_PATTERN.'#';

        foreach (['export', 'validate-export', 'save', 'delete', 'set-status', 'undo', 'undo-history'] as $path) {
            self::assertSame(0, preg_match($pattern, $path), $path);
        }

        self::assertSame(1, preg_match($pattern, 'contact-form'));
        self::assertSame(1, preg_match($pattern, 'my_form-2'));
    }

    public function testSpamHandleDoesNotSwallowMutations(): void
    {
        $pattern = '#'.NativeCpRoutes::SPAM_HANDLE_PATTERN.'#';

        foreach (['allow', 'delete', 'block-ip-address'] as $path) {
            self::assertSame(0, preg_match($pattern, $path), $path);
        }

        self::assertSame(1, preg_match($pattern, 'contact-form'));
    }

    /**
     * @param string[] $warnings
     * @param string[] $suggestions
     * @param string[] $notices
     */
    private function item(array $warnings, array $suggestions, array $notices): DiagnosticItem
    {
        $item = $this->createStub(DiagnosticItem::class);
        $item->method('getWarnings')->willReturn($warnings);
        $item->method('getSuggestions')->willReturn($suggestions);
        $item->method('getNotices')->willReturn($notices);

        return $item;
    }
}
