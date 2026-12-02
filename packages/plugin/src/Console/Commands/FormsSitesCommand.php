<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Console\Command;
use Solspace\Freeform\Commands\FormsController;
use Solspace\Freeform\Console\Commands\Concerns\PrintsConsoleBanner;
use Solspace\Freeform\Library\Persistence\Record as ActiveRecord;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;

/**
 * Craft 6 controller for Yii {@see FormsController::actionSites()}.
 */
class FormsSitesCommand extends Command
{
    use CraftCommand;
    use PrintsConsoleBanner;

    protected $signature = 'freeform:forms:sites
        {--forms= : Form handle(s) or ID(s), comma-separated}
        {--sites= : Site handle(s) or ID(s), comma-separated}
    ';

    protected $description = 'Sets sites for selected Freeform forms.';

    protected $aliases = ['freeform/forms/sites'];

    public function handle(): int
    {
        $this->banner('Changing Form sites');

        $forms = $this->getFormRecords();
        $sites = $this->getSiteRecords();

        if (!$sites) {
            $this->error('No valid sites found');

            return self::FAILURE;
        }

        $siteIds = array_map(static fn (Site $site) => (int) $site->id, $sites);

        foreach ($forms as $record) {
            FormSiteRecord::updateSitesForForm($record->id, $siteIds);

            $this->info("- [#{$record->id}]: {$record->name} - done");
        }

        $this->newLine();
        $this->line('--- done ---');

        return self::SUCCESS;
    }

    /**
     * @return FormRecord[]
     */
    private function getFormRecords(): array
    {
        return $this->getValidFormRecords($this->option('forms'));
    }

    /**
     * @return Site[]
     */
    private function getSiteRecords(): array
    {
        $identifiers = $this->option('sites');
        if (null === $identifiers || '' === $identifiers) {
            return [];
        }

        $parts = array_filter(array_map('trim', explode(',', (string) $identifiers)));
        $matched = [];
        $all = Sites::getAllSites()->all();

        foreach ($parts as $identifier) {
            foreach ($all as $site) {
                if (
                    (is_numeric($identifier) && (int) $site->id === (int) $identifier)
                    || $site->handle === $identifier
                ) {
                    $matched[(int) $site->id] = $site;
                }
            }
        }

        return array_values($matched);
    }

    /**
     * @return FormRecord[]
     */
    private function getValidFormRecords(?string $identifiers): array
    {
        if (null === $identifiers || '' === $identifiers) {
            return [];
        }

        return $this->getValidRecords($identifiers, FormRecord::class) ?? [];
    }

    /**
     * @param class-string<ActiveRecord> $recordClass
     *
     * @return null|array<ActiveRecord>
     */
    private function getValidRecords(string $identifiers, string $recordClass): ?array
    {
        $identifiers = explode(',', $identifiers);

        $ids = $handles = [];
        foreach ($identifiers as $identifier) {
            $identifier = trim($identifier);
            if ('' === $identifier) {
                continue;
            }
            if (is_numeric($identifier)) {
                $ids[] = (int) $identifier;
            } else {
                $handles[] = $identifier;
            }
        }

        $handleToIds = $recordClass::find()
            ->select('id')
            ->where(['handle' => $handles])
            ->column()
        ;

        $ids = array_merge($ids, $handleToIds);
        $ids = array_map('intval', $ids);
        $ids = array_unique($ids);
        $ids = array_filter($ids);

        return $recordClass::findAll(['id' => $ids]);
    }
}
