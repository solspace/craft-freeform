<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Commands\FreeformController;

/**
 * Craft 6 controller for Yii {@see FreeformController::actionConvertHandles()}.
 */
class FreeformConvertHandlesCommand extends Command
{
    use CraftCommand;

    protected $signature = 'freeform:convert-handles
        {--case=camelCase : Case to convert handles to (camelCase|underscores)}
        {--c= : Alias for --case}
        {--dry-run : Preview without saving}
    ';

    protected $description = 'Converts Freeform handles to camel case or underscores (v4→v5 compatibility).';

    protected $aliases = ['freeform/convert-handles'];

    public function handle(): int
    {
        $case = (string) ($this->option('case') ?: $this->option('c') ?: 'camelCase');
        $dryRun = (bool) $this->option('dry-run');

        $caseLabel = match ($case) {
            'underscores' => 'Underscores',
            default => 'Camel Case',
        };

        $this->line('================================================');
        $this->line("=      Converting Handles to {$caseLabel}      =");
        $this->line('================================================');
        $this->newLine();

        if ($dryRun) {
            $this->warn('Dry run enabled. No handles will be saved.');
            $this->newLine();
        }

        $this->convertFavoriteFields($case, $dryRun);
        $this->convertForms($case, $dryRun);
        $this->convertFormsFields($case, $dryRun);

        $this->newLine();
        $this->line(' Done');

        return self::SUCCESS;
    }

    private function convertFavoriteFields(string $case, bool $dryRun): void
    {
        $results = DB::table('freeform_favorite_fields')
            ->pluck('metadata', 'id')
            ->all()
        ;

        foreach ($results as $id => $metadata) {
            $json = json_decode($metadata);

            $originalHandle = $json->handle;
            $newHandle = $this->convertToCase($originalHandle, $case);

            if ($originalHandle !== $newHandle) {
                $json->handle = $newHandle;

                if (!$dryRun) {
                    DB::table('freeform_favorite_fields')
                        ->where('id', $id)
                        ->update(['metadata' => json_encode($json)])
                    ;
                }

                $this->line("Updated Favorite Field Handle: {$originalHandle} -> {$newHandle}");
            }
        }
    }

    private function convertForms(string $case, bool $dryRun): void
    {
        $results = DB::table('freeform_forms')
            ->pluck('metadata', 'id')
            ->all()
        ;

        foreach ($results as $id => $metadata) {
            $json = json_decode($metadata);

            $originalHandle = $json->general->handle;
            $newHandle = $this->convertToCase($originalHandle, $case);

            if ($originalHandle !== $newHandle) {
                $json->general->handle = $newHandle;

                if (!$dryRun) {
                    DB::table('freeform_forms')
                        ->where('id', $id)
                        ->update([
                            'handle' => $newHandle,
                            'metadata' => json_encode($json),
                        ])
                    ;
                }

                $this->line("Updated Form Handle: {$originalHandle} -> {$newHandle}");
            }
        }
    }

    private function convertFormsFields(string $case, bool $dryRun): void
    {
        $results = DB::table('freeform_forms_fields')
            ->pluck('metadata', 'id')
            ->all()
        ;

        foreach ($results as $id => $metadata) {
            $json = json_decode($metadata);

            $originalHandle = $json->handle;
            $newHandle = $this->convertToCase($originalHandle, $case);

            if ($originalHandle !== $newHandle) {
                $json->handle = $newHandle;

                if (!$dryRun) {
                    DB::table('freeform_forms_fields')
                        ->where('id', $id)
                        ->update(['metadata' => json_encode($json)])
                    ;
                }

                $this->line("Updated Form Field Handle: {$originalHandle} -> {$newHandle}");
            }
        }
    }

    private function convertToCase(string $handle, string $case): string
    {
        return match ($case) {
            'underscores' => str_replace(' ', '', str_replace('-', '_', $handle)),
            default => lcfirst(str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $handle)))),
        };
    }
}
