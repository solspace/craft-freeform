<?php

namespace Solspace\Freeform\Services;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Models\Eloquent\EloquentReadGate;
use Solspace\Freeform\Models\Eloquent\FormGroupRepository;
use Solspace\Freeform\Records\FormGroupsEntriesRecord;
use Solspace\Freeform\Records\FormGroupsRecord;

class FormGroupsService extends BaseService
{
    /** Craft 6 Eloquent read path. Lazily created. */
    private ?EloquentReadGate $eloquent = null;

    public function getAllFormGroupsBySiteId(int $siteId): array
    {
        [$resolved, $groups] = $this->eloquent()->attempt(
            static fn (FormGroupRepository $repository): array => $repository->groupsForSite($siteId),
            __METHOD__,
        );

        if ($resolved) {
            return $groups;
        }

        $groupRecords = DB::table('freeform_forms_groups as groups')
            ->select([
                'groups.id',
                'groups.siteId',
                'groups.label',
                'groups.uid',
                'groups.order',
                'groups.dateCreated',
                'groups.dateUpdated',
            ])
            ->where('groups.siteId', $siteId)
            ->orderBy('groups.order')
            ->get()
            ->mapWithKeys(static function ($row) {
                $data = (array) $row;
                $data['formIds'] = [];

                return [(int) $row->id => $data];
            })
            ->all()
        ;

        $groupIds = array_keys($groupRecords);
        if ($groupIds) {
            $groupedFormIds = DB::table('freeform_forms_groups_entries')
                ->select(['groupId', 'formId'])
                ->whereIn('groupId', $groupIds)
                ->get()
            ;

            foreach ($groupedFormIds as $row) {
                $groupId = (int) $row->groupId;
                $formId = (int) $row->formId;
                $groupRecords[$groupId]['formIds'][] = $formId;
            }
        }

        return array_values($groupRecords);
    }

    public function getUnusedFormIds(): array
    {
        $siteId = Sites::getCurrentSite()->id;
        $groups = $this->getAllFormGroupsBySiteId($siteId);

        $allFormIds = $this->getFormsService()->getAllFormIds();
        $usedFormIds = [];
        foreach ($groups as $group) {
            $usedFormIds = array_merge($usedFormIds, $group['formIds']);
        }

        return array_diff($allFormIds, $usedFormIds);
    }

    public function deleteById(int $formId): bool
    {
        $siteId = Sites::getCurrentSite()->id;

        DB::transaction(static function () use ($formId, $siteId): void {
            FormGroupsEntriesRecord::deleteAll([
                'formId' => $formId,
                'groupId' => FormGroupsRecord::find()
                    ->select('id')
                    ->where(['siteId' => $siteId]),
            ]);
        });

        return true;
    }

    /**
     * Test seam / manual override for the Eloquent reader. Pass null to re-evaluate availability.
     */
    public function setEloquentRepository(?FormGroupRepository $repository): void
    {
        $this->eloquent()->set($repository);
    }

    /**
     * @return EloquentReadGate<FormGroupRepository>
     */
    private function eloquent(): EloquentReadGate
    {
        return $this->eloquent ??= new EloquentReadGate(
            FormGroupRepository::isAvailable(...),
            static fn (): FormGroupRepository => new FormGroupRepository(),
        );
    }
}
