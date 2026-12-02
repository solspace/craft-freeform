<?php

namespace Solspace\Freeform\Form\Managers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Elements\Submission;

class ContentFixManager
{
    public mixed $onRename = null;
    public mixed $onNotFound = null;

    public function fixTableNames(): int
    {
        $forms = DB::table('freeform_forms')->pluck('handle', 'id')->all();
        $count = 0;

        foreach (Schema::getTableListing(null, false) as $table) {
            if (!preg_match('/(freeform_submissions_)(.*)_(\d+)$/', $table, $matches)) {
                continue;
            }

            $oldTableName = $matches[1].$matches[2].'_'.$matches[3];
            $formId = (int) $matches[3];

            $originalHandle = $forms[$formId] ?? null;
            if (!$originalHandle) {
                if (\is_callable($this->onNotFound)) {
                    \call_user_func($this->onNotFound, $table);
                }

                continue;
            }

            $newTableName = str_replace(['{{%', '}}'], '', Submission::generateContentTableName($formId, $originalHandle));

            if ($newTableName === $oldTableName) {
                continue;
            }

            if (\is_callable($this->onRename)) {
                \call_user_func($this->onRename, $table, $oldTableName, $newTableName);
            }

            Schema::rename($oldTableName, $newTableName);

            ++$count;
        }

        return $count;
    }
}
