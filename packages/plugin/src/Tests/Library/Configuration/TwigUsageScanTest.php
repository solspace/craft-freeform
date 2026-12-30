<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Library\Configuration\SecurityCheckup;
use Solspace\Freeform\Library\Configuration\TwigUsageScan;
use Solspace\Freeform\Library\DataObjects\Form\Defaults\Defaults;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Library\Templates\TwigDiagnostics;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Notifications\Types\Admin\Admin;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Services\FormsService;

#[CoversClass(TwigUsageScan::class)]
class TwigUsageScanTest extends TestCase
{
    public function testEnabledSettingsWithNoTwigAreOpportunities(): void
    {
        $report = $this->report([
            1 => ['name' => 'Upgraded form', FormTwigScope::COLUMN => FormTwigScope::EXISTING_SCOPES],
            2 => ['name' => 'Restricted form', FormTwigScope::COLUMN => 0],
            3 => ['name' => 'Archived form', 'dateArchived' => '2026-12-29 10:00:00', FormTwigScope::COLUMN => FormTwigScope::EXISTING_SCOPES],
        ], []);

        self::assertSame(8, $report['scanned']);
        foreach (FormTwigScope::cases() as $scope) {
            $items = $report['groups']['unneeded'][SecurityCheckup::CATEGORIES[$scope->category()]];
            self::assertSame(['Upgraded form', 'Archived form'], array_column($items, 'name'));
            self::assertSame([false, true], array_column($items, 'archived'));
            self::assertSame([true, true], array_column($items, 'noTwigFound'));
            self::assertSame(['ffFocus' => $scope->setting()], $items[0]['params']);
        }
    }

    public function testOpportunityRequiresEveryMappingOnTheFormToBeCompatible(): void
    {
        $scope = FormTwigScope::IntegrationMappings;
        $category = SecurityCheckup::CATEGORIES[$scope->category()];
        $forms = [
            7 => ['name' => 'Mixed mappings', FormTwigScope::COLUMN => $scope->value],
            8 => ['name' => 'Compatible mappings', FormTwigScope::COLUMN => $scope->value],
            9 => ['name' => 'Mapping to review', FormTwigScope::COLUMN => $scope->value],
        ];
        $entry = static fn (int $formId, string $label, string $source): array => [
            $category, $label, 'freeform/forms/'.$formId.'/integrations', true, [[$label, $source, 'sandbox', '', []]], $formId,
        ];

        $report = $this->report($forms, [
            $entry(7, 'Compatible title', '{{ form.name }}'),
            $entry(7, 'Unsupported amount', '{{ max(1, 2) }}'),
            $entry(8, 'Title', '{{ form.name }}'),
            $entry(8, 'Name', '{{ firstName }}'),
            $entry(9, 'Incomplete template', '{% if form.name %}'),
        ]);

        $items = $report['groups']['unneeded'][$category];
        self::assertCount(1, $items);
        self::assertSame('Compatible mappings', $items[0]['name']);
        self::assertSame(['Title', 'Name'], $items[0]['checkedFields']);
        self::assertFalse($items[0]['noTwigFound']);
        self::assertSame(['Incomplete template'], array_column($report['groups']['review'][$category], 'name'));
    }

    public function testTemplateOpportunitiesDistinguishSupportedTwigFromPlainContent(): void
    {
        $category = SecurityCheckup::CATEGORIES['database-notifications'];
        $sources = static fn (string $subject): array => [
            ['Subject', $subject, TwigDiagnostics::NOTIFICATION, '', []],
            ['From Email', 'sender@example.test', 'fromEmail', '', []],
        ];
        $report = $this->report([], [
            [$category, 'Plain template', 'freeform/notifications/database/1', true, $sources('New submission')],
            [$category, 'Twig template', 'freeform/notifications/database/2', true, $sources('{{ form.name }}')],
        ]);

        $items = $report['groups']['unneeded'][$category];
        self::assertSame([false, false], array_column($items, 'archived'));
        self::assertSame([false, true], array_column($items, 'hasTwig'));
        self::assertSame([[], ['Subject']], array_column($items, 'twigFields'));
        self::assertSame([['Subject', 'From Email'], ['Subject', 'From Email']], array_column($items, 'checkedFields'));
    }

    public function testNotificationBodiesCanUseGeneralVariablesInRestrictedTwig(): void
    {
        $category = 'Form notification templates';
        $exportCategory = SecurityCheckup::CATEGORIES['scheduled-exports'];
        $timestamp = "Submitted on {{ submission.dateCreated.format('F j, Y') }} at {{ general.time12 }}";
        $sources = [
            ['Subject', 'New submission on {{ general.siteName }}', TwigDiagnostics::NOTIFICATION, '', []],
            ['Email Body (HTML)', '<p>'.$timestamp.'</p>', 'emailHtml', '', []],
            ['Generated plain-text body', $timestamp, 'emailText', '', []],
        ];
        $report = $this->report([], [
            [$category, 'Timestamp', 'freeform/forms/1/notifications/manager', false, $sources],
            [$category, 'Unsupported global', 'freeform/forms/2/notifications/manager', false, [
                ...$sources,
                ['CC', '{{ currentSite.name }}', 'addressList', '', []],
            ]],
            [$exportCategory, 'Scheduled export', 'freeform/export/notifications/1', false, [
                ['Message', '{{ general.time12 }}', 'export', '', []],
            ]],
        ]);

        $items = $report['groups']['attention'][$category];
        self::assertSame(['Unsupported global'], array_column($items, 'name'));
        self::assertSame(['CC'], array_column($items[0]['details'], 'label'));
        self::assertSame(['Scheduled export'], array_column($report['groups']['attention'][$exportCategory], 'name'));
    }

    public function testPostForwardingReportsDestinationsThatNeedReview(): void
    {
        $scan = $this->scan();
        $integration = ['id' => 5, 'class' => PostForwarding::class, 'handle' => 'forwarding', 'name' => 'Forwarding'];
        $sourcesForIntegration = new \ReflectionMethod(TwigUsageScan::class, 'integrationSources');
        $itemForIntegration = new \ReflectionMethod(TwigUsageScan::class, 'integrationItem');
        $urls = [
            1 => 'https://receiver.example/receive/{{ form.handle }}',
            2 => 'https://{{ form.handle }}.example/receive',
            3 => '$FORWARDING_URL',
            4 => 'https://receiver.example/receive',
            5 => 'https://192.0.2.1/receive',
        ];
        $items = [];
        foreach ($urls as $id => $url) {
            $form = ['id' => $id, 'name' => 'Form '.$id, FormRecord::ADVANCED_POST_FORWARDING => 4 === $id ? 5 : null];
            $sources = $sourcesForIntegration->invoke($scan, $integration, ['url' => $url]);
            $items[] = $itemForIntegration->invoke($scan, $form, $integration, FormTwigScope::IntegrationMappings, $sources);
        }

        $report = (new \ReflectionMethod(TwigUsageScan::class, 'buildReport'))->invoke($scan, [], $items);
        $category = SecurityCheckup::CATEGORIES['post-forwarding'];
        $review = $report['groups']['review'][$category];
        self::assertSame(5, $report['scanned']);
        self::assertSame(['Form 2', 'Form 3', 'Form 4', 'Form 5'], array_column($review, 'formName'));
        self::assertSame([], $report['groups']['unneeded']);
        self::assertSame([
            'params' => ['ffFocus' => 'url'],
            'path' => 'freeform/forms/2/integrations/5/forwarding',
        ], $review[0]['details'][0]['target']);
    }

    public function testLegacyReturnUrlReviewFollowsTheSavedCompatibilityFlag(): void
    {
        $source = 'https://{{ form.handle|lower }}.example/thank-you';
        $fingerprint = hash('sha256', $source);
        $form = static fn (int $id, string $name, string $url, ?string $legacy): array => [
            'id' => $id,
            'name' => $name,
            'metadata' => json_encode(['behavior' => ['returnUrl' => $url]]),
            ReturnUrlPolicy::LEGACY_SOURCE => $legacy,
        ];
        $forms = [
            $form(7, 'Legacy destination', $source, $fingerprint),
            $form(8, 'Approved destination', $source, null),
            $form(9, 'Changed destination', $source.'?from=form', $fingerprint),
        ];
        $scan = $this->scan();
        $items = (new \ReflectionMethod(TwigUsageScan::class, 'legacyReturnUrlItems'))->invoke($scan, $forms);
        $report = (new \ReflectionMethod(TwigUsageScan::class, 'buildReport'))->invoke($scan, [], $items);
        $review = $report['groups']['review'][SecurityCheckup::CATEGORIES['return-url-destinations']];

        self::assertSame(['Legacy destination'], array_column($review, 'name'));
        self::assertSame([], $report['groups']['attention']);
        self::assertSame([
            'params' => ['ffFocus' => ReturnUrlPolicy::ALLOWED_ORIGINS],
            'path' => 'freeform/forms/7/settings/success-and-errors',
        ], $review[0]['details'][0]['target']);
    }

    #[TestWith([['recipients' => 'qa@example.test'], 'Recipients', 'recipients'])]
    #[TestWith([['recipients' => [['email' => null]]], 'Recipients', 'recipients'])]
    #[TestWith([['recipientMapping' => 'invalid'], 'Recipient Mapping', 'recipientMapping'])]
    #[TestWith([['recipientMapping' => ['invalid']], 'Recipient Mapping', 'recipientMapping'])]
    #[TestWith([['recipientMapping' => [['recipients' => 'qa@example.test']]], 'Recipient Mapping', 'recipientMapping'])]
    #[TestWith(['invalid JSON', 'Recipients', 'recipients'])]
    public function testMalformedFormNotificationNeedsReviewWithoutStoppingTheScan(array|string $metadata, string $label, string $field): void
    {
        $forms = [7 => ['name' => 'Contact form', 'dateArchived' => '2026-12-29 10:00:00', FormTwigScope::COLUMN => 0]];
        $notifications = [
            ['formId' => 7, 'class' => Admin::class, 'uid' => 'malformed', 'metadata' => \is_array($metadata) ? json_encode(['name' => 'Malformed notification'] + $metadata, \JSON_THROW_ON_ERROR) : $metadata],
            ['formId' => 7, 'class' => Admin::class, 'uid' => 'next', 'metadata' => json_encode([
                'name' => 'Next notification',
                'recipients' => [['email' => '{{ craft.app.name }}']],
            ], \JSON_THROW_ON_ERROR)],
        ];
        $scan = $this->scan();
        $items = (new \ReflectionMethod(TwigUsageScan::class, 'formNotificationItems'))->invoke($scan, $forms, $notifications);
        $report = $this->report($forms, $items);
        $category = 'Form notification recipients';
        $review = $report['groups']['review'][$category];

        self::assertSame(2, $report['scanned']);
        self::assertSame([\is_array($metadata) ? 'Malformed notification' : 'Notification'], array_column($review, 'notificationName'));
        self::assertSame([true], array_column($review, 'archived'));
        self::assertSame($label, $review[0]['details'][0]['label']);
        self::assertSame([
            'params' => ['ffFocus' => $field],
            'path' => 'freeform/forms/7/notifications/malformed',
        ], $review[0]['details'][0]['target']);
        $attention = $report['groups']['attention'][$category];
        self::assertSame(['Next notification'], array_column($attention, 'notificationName'));
        self::assertSame([true], array_column($attention, 'archived'));
    }

    private function report(array $forms, iterable $items): array
    {
        return (new \ReflectionMethod(TwigUsageScan::class, 'buildReport'))->invoke($this->scan(), $forms, $items);
    }

    private function scan(): TwigUsageScan
    {
        $settings = $this->createStub(Settings::class);
        $settings->defaults = $this->createStub(Defaults::class);

        return new TwigUsageScan($this->createStub(FormsService::class), $settings);
    }
}
