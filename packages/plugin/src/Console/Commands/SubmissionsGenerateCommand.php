<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use CraftCms\Cms\Support\Facades\Elements;
use Faker\Factory;
use Illuminate\Console\Command;
use Solspace\Freeform\Bundles\Form\Submissions\FakeDataProvider;
use Solspace\Freeform\Commands\SubmissionsController;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\Pro\SignatureField;
use Solspace\Freeform\Freeform;

/**
 * Craft 6 controller for Yii {@see SubmissionsController::actionGenerate()}.
 */
class SubmissionsGenerateCommand extends Command
{
    use CraftCommand;

    protected $signature = 'freeform:submissions:generate
        {--locale= : Faker locale}
        {--l= : Alias for --locale}
        {--count=1 : Number of submissions to generate}
        {--c= : Alias for --count}
        {--form= : Form handle or ID}
        {--f= : Alias for --form}
        {--authorId= : Author user ID}
        {--a= : Alias for --authorId}
        {--status= : Status handle(s)/id(s), or "any"}
        {--s= : Alias for --status}
        {--spam : Mark generated submissions as spam}
        {--rangeStart= : Start date range (relative wording OK)}
        {--rs= : Alias for --rangeStart}
        {--rangeEnd= : End date range (relative wording OK)}
        {--re= : Alias for --rangeEnd}
        {--verbose : Verbose output}
        {--v : Alias for --verbose}
        {--dry-run : Preview without saving}
    ';

    protected $description = 'Generates Freeform submissions with fake data.';

    protected $aliases = ['freeform/submissions/generate'];

    public function handle(FakeDataProvider $fakeDataProvider): int
    {
        $this->line('===================================');
        $this->line('= Generating Freeform Submissions =');
        $this->line('===================================');
        $this->newLine();

        $locale = $this->option('locale') ?: $this->option('l') ?: Factory::DEFAULT_LOCALE;
        $count = (int) ($this->option('count') ?: $this->option('c') ?: 1);
        $formHandle = $this->option('form') ?: $this->option('f');
        $authorId = $this->option('authorId') ?: $this->option('a');
        $statusOpt = $this->option('status') ?: $this->option('s');
        $spam = (bool) $this->option('spam');
        $rangeStart = $this->option('rangeStart') ?: $this->option('rs');
        $rangeEnd = $this->option('rangeEnd') ?: $this->option('re');
        $verbose = (bool) ($this->option('verbose') || $this->option('v') || $this->option('dry-run'));
        $dryRun = (bool) $this->option('dry-run');

        $faker = $fakeDataProvider->getFaker($locale);
        $freeform = Freeform::getInstance();

        $name = 1 === $count ? Submission::lowerDisplayName() : Submission::pluralLowerDisplayName();
        $this->info("Generating {$count} {$name} for form \"{$formHandle}\"...");
        $this->newLine();

        $form = $freeform->forms->getFormByHandleOrId($formHandle);
        if (!$form) {
            throw new \Exception('No form found. Please specify a valid form handle or ID.');
        }

        $defaultStatus = $form->getSettings()->getGeneral()->defaultStatus;
        $allStatuses = $freeform->statuses->getAllStatuses();

        if ('any' === $statusOpt) {
            $statuses = array_keys($allStatuses);
        } elseif (is_numeric($statusOpt)) {
            $statuses = [$statusOpt];
        } else {
            $statuses = explode(',', (string) $statusOpt);
            $statuses = array_map(
                static function ($status) use ($allStatuses) {
                    if (is_numeric($status)) {
                        return $allStatuses[$status]?->id;
                    }

                    foreach ($allStatuses as $statusModel) {
                        if ($statusModel->handle === $status) {
                            return $statusModel->id;
                        }
                    }

                    return null;
                },
                $statuses,
            );
            $statuses = array_filter($statuses);
        }

        if (empty($statuses)) {
            $statuses = [$defaultStatus];
        }

        if ($dryRun) {
            $this->warn('Dry run enabled. No submissions will be saved.');
            $this->newLine();
        }

        $bar = null;
        if (!$verbose) {
            $bar = $this->output->createProgressBar($count);
            $bar->start();
        }

        for ($i = 0; $i < $count; ++$i) {
            $values = $fakeDataProvider->generate($form, $locale);

            $dateCreated = new \DateTime();
            if ($rangeStart || $rangeEnd) {
                $dateCreated = $faker->dateTimeBetween(
                    $rangeStart ?? '-1 year',
                    $rangeEnd ?? 'now'
                );
            }

            $submission = Submission::create($form);
            $submission->userId = $authorId ? (int) $authorId : null;
            $submission->isSpam = $spam;
            $submission->statusId = $faker->randomElement($statuses);
            $submission->dateCreated = $dateCreated;
            $submission->dateUpdated = $dateCreated;
            $submission->title = Submission::generateTitle($submission, $form);
            $submission->setFormFieldValues($values);

            if (!$dryRun) {
                Elements::saveElement($submission, false, false, true);
            }

            if ($bar) {
                $bar->advance();
            }

            if ($verbose) {
                $signatureFields = $form->getLayout()->getFields(SignatureField::class);
                foreach ($signatureFields as $field) {
                    $values[$field->getHandle()] = '**** redacted ****';
                }

                if (!$dryRun) {
                    $this->line("Submission #{$submission->id} created");
                } else {
                    $number = $i + 1;
                    $this->line("Generated Submission #{$number} preview");
                }

                $this->line("Date Created: {$submission->dateCreated->format('Y-m-d H:i:s')}");
                $this->line("Status: {$submission->getStatus()}");
                $this->line(json_encode($values, \JSON_PRETTY_PRINT));
                $this->newLine();
            }
        }

        if ($bar) {
            $bar->finish();
            $this->newLine();
        }

        $this->info('--- done ---');

        return self::SUCCESS;
    }
}
