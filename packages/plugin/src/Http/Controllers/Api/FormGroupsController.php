<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Transformers\Builder\Form\FormTransformer;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\FormCardHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Records\FormGroupsEntriesRecord;
use Solspace\Freeform\Services\FormGroupsService;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpFoundation\Response;

use function CraftCms\Cms\craftAuth;

/**
 * Native Craft 6 CP endpoint — forms dashboard payload with groups.
 *
 * `GET freeform/api/native/forms/groups` mirrors Yii
 * {@see \Solspace\Freeform\controllers\api\FormGroupsController::get()} (`GET freeform/api/forms/groups`):
 * `PERMISSION_FORMS_ACCESS`, per-user card size/content/range preferences (Pro), archived split, group assembly.
 *
 * POST (save groups) and `groups/move` stay on Yii.
 *
 * Dependencies: `FormGroupsEntriesRecord` (ActiveRecord), `Freeform::getInstance()` (edition / settings).
 */
final class FormGroupsController
{
    use RespondsWithSerializedJson;

    public const DEFAULT_CARD_RANGE = 30;

    public function __construct(
        private readonly FormTransformer $formTransformer,
        private readonly FormGroupsService $formGroupsService,
        private readonly FormsService $forms,
    ) {}

    public function __invoke(Request $request): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $freeform = Freeform::getInstance();
        $isPro = $freeform->isPro();
        $currentSite = Sites::getCurrentSite();

        $siteHandle = $request->query('siteHandle', $currentSite->handle);
        $siteId = (int) $request->query('siteId', $currentSite->id);

        $site = $freeform->settings->isSitesEnabled() ? $siteHandle : SitesHelper::getCurrentCpPageSiteHandle();

        $allForms = $this->formTransformer->transformList(
            array_values($this->forms->getAllForms(sites: $site)),
        );

        $user = craftAuth()->user();
        foreach ($allForms as $form) {
            $form->cardSize = FormCardHelper::normalizeSize(
                $isPro ? $user->getPreference(FormCardHelper::preferenceKey($siteId, $form->uid)) : null,
            );
            $content = FormCardHelper::normalizeContent(
                $isPro ? $user->getPreference(FormCardHelper::contentKey($siteId, $form->uid)) : null,
            );
            $form->cardContent = $content['content'];
            $form->cardFieldId = $content['fieldId'];
        }

        [$forms, $archivedForms] = self::splitArchived($allForms);

        $response = (object) [
            'cardRange' => self::resolveCardRange($isPro ? $user->getPreference(FormCardHelper::rangeKey($siteId)) : null),
            'forms' => $forms,
            'formGroups' => null,
            'archivedForms' => $archivedForms,
        ];

        if ($isPro) {
            $groupRecords = $this->formGroupsService->getAllFormGroupsBySiteId($siteId);

            $entryFormIds = [];
            foreach ($groupRecords as $groupRecord) {
                $entryFormIds[$groupRecord['id']] = array_map(
                    static fn (FormGroupsEntriesRecord $entry) => $entry->formId,
                    FormGroupsEntriesRecord::find()
                        ->where(['groupId' => $groupRecord['id']])
                        ->orderBy(['order' => \SORT_ASC])
                        ->all(),
                );
            }

            $assembled = self::assembleGroups($groupRecords, $entryFormIds, $forms);

            $response->forms = $assembled['remainingForms'];
            $response->formGroups = ['siteId' => $siteId, 'site' => $siteHandle, 'groups' => $assembled['groups']];
        }

        return $this->serializedJson($response);
    }

    /**
     * Stored range if it is one of {@see FormCardHelper::RANGES}, else {@see self::DEFAULT_CARD_RANGE}.
     */
    public static function resolveCardRange(mixed $days): int
    {
        return $days && \in_array($days, FormCardHelper::RANGES, true) ? $days : self::DEFAULT_CARD_RANGE;
    }

    /**
     * @param object[] $forms objects with a nullable `dateArchived` property
     *
     * @return array{0: list<object>, 1: list<object>} [active, archived]
     */
    public static function splitArchived(array $forms): array
    {
        return [
            array_values(array_filter($forms, static fn ($form) => null === $form->dateArchived)),
            array_values(array_filter($forms, static fn ($form) => null !== $form->dateArchived)),
        ];
    }

    /**
     * @param list<array{id: mixed, uid: mixed, label: mixed}> $groupRecords
     * @param array<int|string, list<int>>                     $entryFormIds ordered form IDs keyed by group ID
     * @param object[]                                         $forms        active forms (objects with `id`)
     *
     * @return array{groups: list<array>, remainingForms: list<object>}
     */
    public static function assembleGroups(array $groupRecords, array $entryFormIds, array $forms): array
    {
        $formsById = array_column($forms, null, 'id');

        $groups = [];
        $formIdsInGroups = [];
        foreach ($groupRecords as $groupRecord) {
            $formIds = $entryFormIds[$groupRecord['id']] ?? [];
            $formIdsInGroups = array_merge($formIdsInGroups, $formIds);

            $groups[] = [
                'uid' => $groupRecord['uid'],
                'label' => $groupRecord['label'],
                'formIds' => $formIds,
                'forms' => array_values(array_filter(array_map(
                    static fn ($formId) => $formsById[$formId] ?? null,
                    $formIds,
                ))),
            ];
        }

        return [
            'groups' => $groups,
            'remainingForms' => array_values(array_filter(
                $forms,
                static fn ($form) => !\in_array($form->id, $formIdsInGroups),
            )),
        ];
    }
}
