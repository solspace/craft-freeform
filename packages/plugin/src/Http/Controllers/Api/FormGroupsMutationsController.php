<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Concerns\TranslatesYiiExceptions;
use Solspace\Freeform\Library\Helpers\FormOrderHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Models\Eloquent\FormGroupEntryModel;
use Solspace\Freeform\Models\Eloquent\FormGroupRepository;
use Solspace\Freeform\Records\FormGroupsEntriesRecord;
use Solspace\Freeform\Records\FormGroupsRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Services\FormDashboardWidgetsService;
use Solspace\Freeform\Services\FormGroupsService;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Native Craft 6 CP endpoints — form group writes.
 *
 *  `POST freeform/api/native/forms/groups` → {@see self::save()}
 *  `POST freeform/api/native/forms/groups/move` → {@see self::move()}
 *
 * Mirror Yii {@see FormGroupsController::post()} / `actionMove()`:
 * `PERMISSION_FORMS_MANAGE` + Pro, same transaction / mutex / ordering logic, same responses
 * (`save` → empty 200, `move` → 204).
 *
 * Behaviour differences vs Yii:
 *  `save` validates the payload (`siteId` positive int and an editable site, `groups` a list of
 *    `{uid, label, formIds[]}`); Yii accepted anything and 500'd on malformed data. Malformed → 400,
 *    non-editable site → 403.
 *  Yii `HttpException`s raised inside shared services are re-thrown as Symfony exceptions.
 *
 * Eloquent writes when `FREEFORM_ELOQUENT_FORM_GROUPS` / umbrella is on (AR fallback).
 */
final class FormGroupsMutationsController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;
    use TranslatesYiiExceptions;

    public const MAX_WIDGETS = 30;
    private const MOVE_LOCK = 'freeform-form-card-move';

    public function __construct(
        private readonly FormGroupsService $formGroupsService,
        private readonly FormsService $forms,
        private readonly FormDashboardWidgetsService $widgets,
    ) {}

    public function save(Request $request): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_MANAGE);
        $this->requirePro('Form groups require Pro');

        $body = $this->body($request);
        $siteId = self::parsePositiveInt($body['siteId'] ?? null, 'Invalid site');
        $this->requireEditableSite($siteId);
        $groups = self::parseGroups($body['groups'] ?? null);

        return DB::transaction(function () use ($siteId, $groups) {
            if (FormGroupRepository::isAvailable()) {
                $this->persistGroupsViaEloquent($siteId, $groups);

                return $this->emptyJson(200);
            }

            if (empty($groups)) {
                $groupIds = FormGroupsRecord::find()->select('id')->where(['siteId' => $siteId])->column();

                if (!empty($groupIds)) {
                    FormGroupsEntriesRecord::deleteAll(['groupId' => $groupIds]);
                }

                FormGroupsRecord::deleteAll(['siteId' => $siteId]);

                return $this->emptyJson(200);
            }

            $processedGroupIds = [];
            $processedFormEntryIds = [];

            foreach ($groups as $order => $group) {
                $groupRecord = $group['uid']
                    ? FormGroupsRecord::findOne(['uid' => $group['uid'], 'siteId' => $siteId])
                    : null;
                $groupRecord ??= new FormGroupsRecord();

                $groupRecord->uid = $group['uid'];
                $groupRecord->siteId = $siteId;
                $groupRecord->label = $group['label'];
                $groupRecord->order = $order;

                if (!$groupRecord->save()) {
                    throw new \RuntimeException('Failed to save the form group record');
                }

                $processedGroupIds[] = $groupRecord->id;

                foreach ($group['formIds'] as $formOrder => $formId) {
                    $entryRecord = FormGroupsEntriesRecord::findOne(['groupId' => $groupRecord->id, 'formId' => $formId])
                        ?? new FormGroupsEntriesRecord();

                    $entryRecord->groupId = $groupRecord->id;
                    $entryRecord->formId = $formId;
                    $entryRecord->order = $formOrder;

                    if (!$entryRecord->save()) {
                        throw new \RuntimeException('Failed to save the form group entry');
                    }

                    $processedFormEntryIds[] = $entryRecord->id;
                }
            }

            FormGroupsRecord::deleteAll(['and', ['siteId' => $siteId], ['not in', 'id', $processedGroupIds]]);
            FormGroupsEntriesRecord::deleteAll(['and', ['groupId' => $processedGroupIds], ['not in', 'id', $processedFormEntryIds]]);

            return $this->emptyJson(200);
        });
    }

    /**
     * Move one card using the current stored order, preserving forms outside the dashboard's site.
     */
    public function move(Request $request): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_MANAGE);
        $this->requirePro();

        $freeform = Freeform::getInstance();
        $move = self::parseMove($this->body($request));
        $this->requireEditableSite($move['siteId'], 'User cannot edit this site');

        // All dashboard moves share a lock because unassigned ordering is global.
        $lock = Cache::lock(self::MOVE_LOCK, 5);
        if (!$lock->get()) {
            throw new BadRequestHttpException('Forms are being rearranged. Please try again.');
        }

        try {
            DB::transaction(function () use ($move, $freeform): void {
                $this->translatingYiiExceptions(fn () => $this->applyMove($move, $freeform->isPro()));
            });
        } finally {
            $lock->release();
        }

        return $this->emptyJson(204);
    }

    /**
     * @return list<array{uid: ?string, label: string, formIds: list<int>}>
     *
     * @throws BadRequestHttpException
     */
    public static function parseGroups(mixed $groups): array
    {
        if (null === $groups || '' === $groups || [] === $groups) {
            return [];
        }

        if (!\is_array($groups)) {
            throw new BadRequestHttpException('Invalid form groups');
        }

        $parsed = [];
        foreach (array_values($groups) as $group) {
            if (!\is_array($group)) {
                throw new BadRequestHttpException('Invalid form groups');
            }

            $uid = $group['uid'] ?? null;
            if (null !== $uid && (!\is_string($uid) || '' === $uid)) {
                throw new BadRequestHttpException('Invalid form groups');
            }

            $formIds = $group['formIds'] ?? [];
            if (!\is_array($formIds)) {
                throw new BadRequestHttpException('Invalid form groups');
            }

            $ids = [];
            foreach (array_values($formIds) as $formId) {
                $ids[] = self::parsePositiveInt($formId, 'Invalid form groups');
            }

            $label = $group['label'] ?? '';

            $parsed[] = [
                'uid' => $uid,
                'label' => \is_string($label) ? $label : '',
                'formIds' => $ids,
            ];
        }

        return $parsed;
    }

    /**
     * @param array<int|string, mixed> $body
     *
     * @return array{formId: int, beforeId: ?int, groupUid: ?string, siteId: int, widgets: ?array}
     *
     * @throws BadRequestHttpException
     */
    public static function parseMove(array $body): array
    {
        $options = ['options' => ['min_range' => 1]];

        $formId = filter_var($body['formId'] ?? null, \FILTER_VALIDATE_INT, $options);
        $beforeId = $body['beforeId'] ?? null;
        $beforeId = null === $beforeId ? null : filter_var($beforeId, \FILTER_VALIDATE_INT, $options);
        $groupUid = $body['groupUid'] ?? null;
        $siteId = filter_var($body['siteId'] ?? null, \FILTER_VALIDATE_INT, $options);

        if (!$formId || false === $beforeId || !$siteId || (null !== $groupUid && (!\is_string($groupUid) || '' === $groupUid))) {
            throw new BadRequestHttpException('Invalid form move');
        }

        return [
            'formId' => $formId,
            'beforeId' => $beforeId,
            'groupUid' => $groupUid,
            'siteId' => $siteId,
            'widgets' => self::parseWidgets($body['widgets'] ?? null),
        ];
    }

    /**
     * @throws BadRequestHttpException
     */
    public static function parseWidgets(mixed $widgets): ?array
    {
        if (null === $widgets) {
            return null;
        }

        if (!\is_array($widgets) || \count($widgets) > self::MAX_WIDGETS || array_filter($widgets, static fn ($item) => !\is_array($item))) {
            throw new BadRequestHttpException('Invalid widget layout.');
        }

        return $widgets;
    }

    /**
     * @throws BadRequestHttpException
     */
    public static function parsePositiveInt(mixed $value, string $message): int
    {
        $int = filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$int) {
            throw new BadRequestHttpException($message);
        }

        return $int;
    }

    /**
     * @param list<array{uid: string, label: string, formIds: list<int>}> $groups
     */
    private function persistGroupsViaEloquent(int $siteId, array $groups): void
    {
        $repository = new FormGroupRepository();

        if (empty($groups)) {
            $repository->deleteGroupsForSite($siteId);

            return;
        }

        $processedGroupIds = [];
        $processedFormEntryIds = [];

        foreach ($groups as $order => $group) {
            $row = $repository->upsertGroupByUid((string) $group['uid'], $siteId, [
                'siteId' => $siteId,
                'label' => $group['label'],
                'order' => $order,
            ]);
            $groupId = (int) $row['id'];
            $processedGroupIds[] = $groupId;

            foreach ($group['formIds'] as $formOrder => $formId) {
                $entry = $repository->upsertEntry($groupId, (int) $formId, ['order' => $formOrder]);
                $processedFormEntryIds[] = (int) $entry['id'];
            }
        }

        $repository->deleteGroupsExcept($siteId, $processedGroupIds);
        $repository->deleteEntriesExcept($processedGroupIds, $processedFormEntryIds);
    }

    /**
     * @param array{formId: int, beforeId: ?int, groupUid: ?string, siteId: int, widgets: ?array} $move
     */
    private function applyMove(array $move, bool $isPro): void
    {
        ['formId' => $formId, 'beforeId' => $beforeId, 'groupUid' => $groupUid, 'siteId' => $siteId] = $move;

        $site = Sites::getSiteById($siteId);
        $visibleForms = $this->forms->getAllNonArchivedForms(sites: SitesHelper::isEnabled() ? $site->handle : null);
        if (!isset($visibleForms[$formId]) || (null !== $beforeId && !isset($visibleForms[$beforeId]))) {
            throw new BadRequestHttpException('Form is no longer available in this site');
        }

        $groups = $isPro ? $this->formGroupsService->getAllFormGroupsBySiteId($siteId) : [];
        $groupIds = array_column($groups, 'id');
        $target = null;
        foreach ($groups as $group) {
            if ($group['uid'] === $groupUid) {
                $target = $group;
            }
        }
        if (null !== $groupUid && null === $target) {
            throw new BadRequestHttpException('Form group no longer exists');
        }

        if (null !== $target) {
            $ids = FormGroupsEntriesRecord::find()->select('formId')->where(['groupId' => $target['id']])->orderBy(['order' => \SORT_ASC, 'id' => \SORT_ASC])->column();
        } else {
            $groupedIds = $groupIds ? FormGroupsEntriesRecord::find()->select('formId')->where(['groupId' => $groupIds])->column() : [];
            $ids = FormRecord::find()->select('id')->where(['dateArchived' => null])->andWhere(['not in', 'id', $groupedIds])->orderBy(['order' => \SORT_ASC, 'id' => \SORT_ASC])->column();
        }
        $ids = FormOrderHelper::moveBefore($ids, $formId, $beforeId);

        if ($groupIds) {
            if (FormGroupRepository::isAvailable()) {
                FormGroupEntryModel::query()
                    ->whereIn('groupId', $groupIds)
                    ->where('formId', $formId)
                    ->delete()
                ;
            } else {
                FormGroupsEntriesRecord::deleteAll(['groupId' => $groupIds, 'formId' => $formId]);
            }
        }

        if (null !== $target) {
            if (FormGroupRepository::isAvailable()) {
                $repository = new FormGroupRepository();
                foreach ($ids as $order => $id) {
                    $repository->upsertEntry((int) $target['id'], (int) $id, ['order' => $order]);
                }
            } else {
                foreach ($ids as $order => $id) {
                    $entry = FormGroupsEntriesRecord::findOne(['groupId' => $target['id'], 'formId' => $id]) ?? new FormGroupsEntriesRecord();
                    $entry->groupId = $target['id'];
                    $entry->formId = $id;
                    $entry->order = $order;
                    if (!$entry->save()) {
                        throw new \RuntimeException('Could not save form position');
                    }
                }
            }
        } else {
            // Reinsert only this form into the global order, retaining grouped/archived/other-site forms.
            $allIds = FormRecord::find()->select('id')->orderBy(['order' => \SORT_ASC, 'id' => \SORT_ASC])->column();
            $allIds = FormOrderHelper::moveBefore($allIds, $formId, $beforeId);
            foreach ($allIds as $order => $id) {
                DB::table('freeform_forms')->where('id', $id)->update(['order' => $order]);
            }
        }

        if (null !== $move['widgets']) {
            $this->widgets->requireAccess($siteId);
            $this->widgets->updateLayout($siteId, $move['widgets']);
        }
    }

    private function requireEditableSite(int $siteId, string $message = 'User cannot access this site'): void
    {
        if (!\in_array($siteId, SitesHelper::getEditableSiteIds() ?? [], true)) {
            throw new AccessDeniedHttpException($message);
        }
    }
}
