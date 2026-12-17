<?php

namespace Solspace\Freeform\Tests\Integrations\Single;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Settings\Implementations\GeneralSettings;
use Solspace\Freeform\Form\Settings\Settings;
use Solspace\Freeform\Integrations\Single\FormMonitor\FormMonitor;

#[CoversClass(FormMonitor::class)]
class FormMonitorSubmissionResultTest extends TestCase
{
    #[DataProvider('cases')]
    public function testSubmissionResult(bool $hasErrors, bool $storeData, bool $hasOptIn, ?int $submissionId, bool $expected): void
    {
        $general = new GeneralSettings();
        $general->storeData = $storeData;

        $settings = $this->createStub(Settings::class);
        $settings->method('getGeneral')->willReturn($general);

        $form = $this->createStub(Form::class);
        $form->method('hasErrors')->willReturn($hasErrors);
        $form->method('getSettings')->willReturn($settings);
        $form->method('hasOptInPermission')->willReturn($hasOptIn);

        $submission = $this->createStub(Submission::class);
        $submission->method('getId')->willReturn($submissionId);

        $integration = (new \ReflectionClass(FormMonitor::class))->newInstanceWithoutConstructor();

        self::assertSame($expected, $integration->isSubmissionSuccessful($form, $submission));
    }

    /**
     * @return iterable<string, array{bool, bool, bool, ?int, bool}>
     */
    public static function cases(): iterable
    {
        // hasErrors, storeData, hasOptIn, submissionId, expected success
        yield 'stored with id' => [false, true, true, 12, true];

        yield 'stored but no id is a failure' => [false, true, true, null, false];

        yield 'storage disabled, no id is still a success' => [false, false, true, null, true];

        yield 'opt-in missing, no id is still a success' => [false, true, false, null, true];

        yield 'form errors always fail' => [true, true, true, 12, false];

        yield 'form errors fail even without storage' => [true, false, true, null, false];
    }
}
