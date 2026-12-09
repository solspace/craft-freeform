<?php

namespace Solspace\Freeform\Services;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;

class FormTrashService
{
    /** Call inside the merge transaction with the original form already locked. */
    public static function trashIfEmpty(Connection $db, int $id): bool
    {
        $submission = $db->table(Submission::TABLE_STD)->where('formId', $id)->lockForUpdate()->first(['id']);
        if ($submission) {
            return false;
        }

        return self::markTrashed($db, $id, fromMerge: true);
    }

    public function moveToTrash(int $id): void
    {
        $this->withFormLock($id, function () use ($id): void {
            DB::connection()->transaction(function (Connection $db) use ($id): void {
                $locked = $db->table(FormRecord::TABLE_STD)->where('id', $id)->whereNull('dateTrashed')->lockForUpdate()->first(['id']);
                if (!$locked || !$this->manageableForms()->where('forms.id', $id)->exists()) {
                    throw new \DomainException(Freeform::t('This form is no longer available.'));
                }
                BackgroundFormMergeService::requireFormsAvailable([$id]);
                self::markTrashed($db, $id, fromMerge: false);
            });
        });
    }

    public function listForms(bool $mergeOnly = false): array
    {
        $forms = $this->trashedForms($mergeOnly)
            ->select(['forms.id', 'forms.name', 'forms.handle', 'forms.dateTrashed', 'forms.trashedFromMerge', 'forms.metadata'])
            ->orderByDesc('forms.dateTrashed')
            ->orderByDesc('forms.id')
            ->get()->map(static fn (object $row): array => (array) $row)->all()
        ;

        $submissionCounts = $forms ? DB::table(Submission::TABLE_STD)
            ->select('formId')->selectRaw('COUNT(*) as submission_count')
            ->whereIn('formId', array_column($forms, 'id'))
            ->groupBy('formId')
            ->pluck('submission_count', 'formId')->all() : [];

        foreach ($forms as &$form) {
            $metadata = json_decode((string) $form['metadata'], true);
            $color = $metadata['general']['color'] ?? null;
            $form['color'] = \is_string($color) ? $color : '';
            $count = (int) ($submissionCounts[$form['id']] ?? 0);
            $form['deleteMessage'] = $this->deleteMessage($count, (bool) $form['trashedFromMerge']);
            unset($form['metadata']);
        }

        return $forms;
    }

    public function change(int $id, bool $permanent, bool $mergeOnly = false): void
    {
        $this->withFormLock($id, function () use ($id, $permanent, $mergeOnly): void {
            $row = $this->trashedForms($mergeOnly)->where('forms.id', $id)->first();
            if (!$row) {
                throw new \DomainException(Freeform::t('This form is no longer available in Trash.'));
            }
            $forms = Freeform::getInstance()->forms;
            if ($permanent) {
                if (!$forms->deleteById($id, onlyIfEmpty: (bool) $row->trashedFromMerge, trashOnly: true)) {
                    throw new \DomainException(Freeform::t('The form could not be permanently deleted. Restore it to check its submissions.'));
                }

                return;
            }

            DB::table(FormRecord::TABLE_STD)->where('id', $id)->whereNotNull('dateTrashed')
                ->update(['dateTrashed' => null, 'trashedFromMerge' => false])
            ;
            $forms->clearFormCache();
        });
    }

    private function deleteMessage(int $count, bool $fromMerge): array
    {
        $unavailable = $fromMerge && $count > 0;
        $summary = match (true) {
            $unavailable => 'The original form still has {submissions}. Restore the form to access its submissions.',
            $fromMerge => 'This removes the original form and its settings. It has {submissions}.',
            0 === $count => 'This will delete the form and its settings. It has {submissions}.',
            default => 'This will delete the form and its {submissions}.',
        };
        $marker = '__SUBMISSIONS__';
        [$before, $after] = array_pad(explode($marker, Freeform::t($summary, ['submissions' => $marker]), 2), 2, '');

        return [
            'before' => $before,
            'submissions' => Freeform::t('{count, plural, =0{no submissions} one{# submission} other{# submissions}}', ['count' => $count]),
            'after' => $after,
            'note' => $fromMerge ? Freeform::t('Submissions already moved stay in the receiving form.') : null,
            'warning' => $unavailable ? null : Freeform::t('This can’t be undone.'),
        ];
    }

    private static function markTrashed(Connection $db, int $id, bool $fromMerge): bool
    {
        $changed = $db->table(FormRecord::TABLE_STD)->where('id', $id)->whereNull('dateTrashed')->update([
            'dateTrashed' => gmdate('Y-m-d H:i:s'),
            'trashedFromMerge' => $fromMerge,
        ]);
        Freeform::getInstance()->forms->clearFormCache();

        return 1 === $changed;
    }

    private function withFormLock(int $id, callable $action): void
    {
        $lock = Cache::lock(FormMergeService::layoutLock($id), 300);
        if (!$lock->get()) {
            throw new \DomainException(Freeform::t('This form is busy. Try again shortly.'));
        }

        try {
            $action();
        } finally {
            $lock->release();
        }
    }

    private function trashedForms(bool $mergeOnly): Builder
    {
        $query = $this->manageableForms()->whereNotNull('forms.dateTrashed');
        if ($mergeOnly) {
            $query->where('forms.trashedFromMerge', true);
        }

        return $query;
    }

    private function manageableForms(): Builder
    {
        $query = DB::table(FormRecord::TABLE_STD.' as forms');
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_DELETE)) {
            return $query->whereIn('forms.id', []);
        }

        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE)) {
            $query->whereIn('forms.id', PermissionHelper::getNestedPermissionIds(Freeform::PERMISSION_FORMS_MANAGE));
        }
        if (SitesHelper::isEnabled() && !PermissionHelper::isAdmin()) {
            $sites = SitesHelper::getEditableSiteIds();
            if (!$sites) {
                return $query->whereIn('forms.id', []);
            }
            $formSites = DB::table(FormSiteRecord::TABLE.' as fs')->whereColumn('fs.formId', 'forms.id');
            $query->where(static function (Builder $query) use ($formSites, $sites): void {
                $query->whereNotExists($formSites)
                    ->orWhereExists((clone $formSites)->whereIn('fs.siteId', $sites))
                ;
            });
        }

        return $query;
    }
}
