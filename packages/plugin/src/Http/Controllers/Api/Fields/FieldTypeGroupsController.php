<?php

namespace Solspace\Freeform\Http\Controllers\Api\Fields;

use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Fields\Types\FieldTypesProvider;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\Eloquent\FieldTypeGroupRepository;
use Solspace\Freeform\Records\FieldTypeGroupRecord;
use Solspace\Freeform\Records\SoftFieldTypeGroupRecord;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Native Craft 6 CP endpoints — field type groups.
 *
 *  `GET freeform/api/native/fields/types/groups` → {@see self::index()} `{types, groups: {hidden, grouped}}`
 *  `POST freeform/api/native/fields/types/groups` → {@see self::store()} body `{grouped[], hidden[]}` 200 (empty)
 *
 * Mirror Yii {@see GroupsController}. The payload assembly is extracted into the pure
 * {@see self::assemble()} (Pro: custom groups + hidden types; other editions: groups filtered to registered
 * types, empty groups dropped). Save semantics are unchanged: every group row is deleted and recreated,
 * with a `__freeform_hidden__` row carrying the hidden types.
 *
 * Dependencies: `FieldTypeGroupRecord` (ActiveRecord), `Freeform::getInstance()->isPro()`.
 */
final class FieldTypeGroupsController
{
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public const HIDDEN_LABEL = '__freeform_hidden__';

    public function __construct(
        private readonly FieldTypesProvider $fieldTypesProvider,
    ) {}

    public function index(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $records = FieldTypeGroupRecord::softAvailable()
            ? SoftFieldTypeGroupRecord::find()->all()
            : FieldTypeGroupRecord::find()->all();

        $rows = array_map(
            static fn (object $group): array => $group->toArray(),
            $records,
        );

        return $this->serializedJson(self::assemble(
            $rows,
            array_values($this->fieldTypesProvider->getRegisteredTypes()),
            Freeform::getInstance()->isPro(),
        ));
    }

    public function store(Request $request): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_MANAGE);
        if (!app(LimitedUserChecker::class)->can('layout.fieldManager')) {
            throw new AccessDeniedHttpException('User is not permitted to manage field type groups.');
        }

        $parsed = self::parseGroups($this->body($request));

        if (FieldTypeGroupRecord::softAvailable()) {
            SoftFieldTypeGroupRecord::deleteAll();

            $hidden = new SoftFieldTypeGroupRecord();
            $hidden->label = self::HIDDEN_LABEL;
            $hidden->types = json_encode($parsed['hidden']);
            $hidden->save(false);

            foreach ($parsed['groups'] as $group) {
                $record = new SoftFieldTypeGroupRecord();
                if ($group['uid']) {
                    $record->uid = $group['uid'];
                }
                $record->label = $group['label'];
                $record->color = $group['color'];
                $record->types = $group['types'] ? json_encode($group['types']) : '[]';
                $record->save(false);
            }
        } elseif (FieldTypeGroupRepository::isAvailable()) {
            $repository = new FieldTypeGroupRepository();
            $repository->deleteAll();
            $repository->createRow([
                'label' => self::HIDDEN_LABEL,
                'types' => json_encode($parsed['hidden']),
            ]);
            foreach ($parsed['groups'] as $group) {
                $repository->createRow(
                    [
                        'label' => $group['label'],
                        'color' => $group['color'],
                        'types' => $group['types'] ? json_encode($group['types']) : '[]',
                    ],
                    $group['uid'] ?: null,
                );
            }
        } else {
            FieldTypeGroupRecord::deleteAll();

            $hidden = new FieldTypeGroupRecord();
            $hidden->label = self::HIDDEN_LABEL;
            $hidden->types = json_encode($parsed['hidden']);
            $hidden->save();

            foreach ($parsed['groups'] as $group) {
                $record = new FieldTypeGroupRecord();
                $record->uid = $group['uid'];
                $record->label = $group['label'];
                $record->color = $group['color'];
                $record->types = $group['types'] ? json_encode($group['types']) : '[]';
                $record->save();
            }
        }

        return $this->emptyJson(200);
    }

    /**
     * @param array<int|string, mixed> $body
     *
     * @return array{hidden: list<string>, groups: list<array{uid: ?string, label: ?string, color: ?string, types: list<string>}>}
     */
    public static function parseGroups(array $body): array
    {
        $hidden = $body['hidden'] ?? [];
        $groups = $body['grouped'] ?? [];

        $parsed = [];
        foreach (\is_array($groups) ? $groups : [] as $group) {
            if (!\is_array($group)) {
                continue;
            }

            $types = $group['types'] ?? [];

            $parsed[] = [
                'uid' => isset($group['uid']) && \is_string($group['uid']) ? $group['uid'] : null,
                'label' => isset($group['label']) && \is_string($group['label']) ? $group['label'] : null,
                'color' => isset($group['color']) && \is_string($group['color']) ? $group['color'] : null,
                'types' => self::stringList(\is_array($types) ? $types : []),
            ];
        }

        return [
            'hidden' => self::stringList(\is_array($hidden) ? $hidden : []),
            'groups' => $parsed,
        ];
    }

    /**
     * @param list<array<string, mixed>> $groups          rows as returned by `FieldTypeGroupRecord::toArray()`
     * @param list<string>               $registeredTypes
     */
    public static function assemble(array $groups, array $registeredTypes, bool $isPro): \stdClass
    {
        $response = (object) [
            'types' => [],
            'groups' => [
                'hidden' => [],
                'grouped' => [],
            ],
        ];

        $assigned = [];

        if ($isPro) {
            $hiddenTypes = [];
            $grouped = [];

            foreach ($groups as $group) {
                $types = self::decodeTypes($group['types'] ?? null);
                $assigned = array_merge($assigned, $types);

                if (self::HIDDEN_LABEL === ($group['label'] ?? null)) {
                    $hiddenTypes = array_merge($hiddenTypes, $types);

                    continue;
                }

                $group['types'] = $types;
                $grouped[] = $group;
            }

            $response->types = array_values(array_diff($registeredTypes, $assigned, $hiddenTypes));
            $response->groups = (object) [
                'hidden' => $hiddenTypes,
                'grouped' => $grouped,
            ];

            return $response;
        }

        $filtered = [];
        foreach ($groups as $group) {
            $types = array_values(array_filter(
                self::decodeTypes($group['types'] ?? null),
                static fn ($type) => \in_array($type, $registeredTypes, true),
            ));

            $assigned = array_merge($assigned, $types);

            $filtered[] = (object) [
                'uid' => $group['uid'] ?? null,
                'label' => $group['label'] ?? null,
                'color' => $group['color'] ?? null,
                'types' => $types,
            ];
        }

        $response->types = array_values(array_diff($registeredTypes, $assigned));
        $response->groups['grouped'] = array_values(array_filter(
            $filtered,
            static fn (\stdClass $group): bool => !empty($group->types),
        ));

        return $response;
    }

    /**
     * @return list<string>
     */
    public static function decodeTypes(mixed $json): array
    {
        $decoded = \is_string($json) ? json_decode($json, true) : $json;

        return \is_array($decoded) ? self::stringList($decoded) : [];
    }

    /**
     * @param array<int|string, mixed> $values
     *
     * @return list<string>
     */
    private static function stringList(array $values): array
    {
        return array_values(array_filter($values, '\is_string'));
    }
}
