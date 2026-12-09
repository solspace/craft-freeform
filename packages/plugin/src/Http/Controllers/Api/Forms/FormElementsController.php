<?php

namespace Solspace\Freeform\Http\Controllers\Api\Forms;

use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\controllers\api\forms\ElementsController;
use Solspace\Freeform\FieldTypes\FormFieldType;
use Solspace\Freeform\Http\Controllers\Concerns\RequiresFormAccess;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoint — Craft elements that use a form through a Freeform form field
 * ("form usage" panel,,).
 *
 * `GET freeform/api/native/forms/{id}/elements` mirrors Yii {@see ElementsController::actionGet()}: the same query
 * over `elements_sites.content` (MySQL JSON / PostgreSQL), site from `?site=` (id or handle) falling back to
 * the current site, optional `?limit=` (1–50, default 5) + `?offset=` pagination that changes the body to
 * `{items, total, offset, limit}`. A missing form is a 404.
 *
 * *Diff:* requires `FORMS_ACCESS` (global or per-form) via {@see RequiresFormAccess}; Yii only required CP access.
 */
final class FormElementsController
{
    use RequiresFormAccess;
    use RespondsWithSerializedJson;

    public const DEFAULT_LIMIT = 5;
    public const MAX_LIMIT = 50;

    public function __construct(
        private readonly FormsService $forms,
    ) {}

    public function __invoke(Request $request, int $id): Response
    {
        $this->requireFormAccess($id);

        $form = $this->forms->getFormById($id);
        if (!$form) {
            throw new NotFoundHttpException("Form with ID {$id} not found");
        }

        $site = SitesHelper::getPostedSite() ?? Sites::getCurrentSite();

        ['paginated' => $paginated, 'limit' => $limit, 'offset' => $offset] = self::parsePagination($request->query());

        $fieldUids = $this->formFieldUids();
        if (empty($fieldUids)) {
            return $this->jsonPayload(self::toPayload([], 0, $paginated, $limit, $offset));
        }

        $driver = DB::connection()->getDriverName();
        $query = DB::table('elements_sites as es')
            ->select('es.elementId')
            ->join('elements as e', 'e.id', '=', 'es.elementId')
            ->where(static function ($q) use ($fieldUids, $driver, $id) {
                foreach (array_unique($fieldUids) as $uuid) {
                    if ('mysql' === $driver) {
                        $q->orWhereRaw(
                            'JSON_UNQUOTE(JSON_EXTRACT(es.content, ?)) = ?',
                            ['$."'.$uuid.'"', (string) $id],
                        );
                    } elseif ('pgsql' === $driver) {
                        $q->orWhereRaw('es.content->>? = ?', [$uuid, (string) $id]);
                    } else {
                        throw new \RuntimeException("Unsupported driver: {$driver}");
                    }
                }
            })
            ->whereNull('e.draftId')
            ->whereNull('e.revisionId')
            ->whereNull('e.dateDeleted')
            ->where('es.enabled', true)
            ->where('es.siteId', $site->id)
            ->distinct()
        ;

        $total = $paginated ? (int) (clone $query)->count() : 0;
        if ($paginated) {
            $query->limit($limit)->offset($offset);
        }

        $elements = [];
        foreach ($query->orderBy('es.elementId')->pluck('elementId') as $elementId) {
            $element = Elements::getElementById($elementId, siteId: $site->id);
            if (!$element) {
                continue;
            }

            $elements[] = self::toItem(
                (int) $element->id,
                $element instanceof User ? ($element->fullName ?: $element->username) : $element->title,
                $element::displayName(),
                $element->getStatus(),
                $element->getCpEditUrl(),
            );
        }

        return $this->jsonPayload(self::toPayload($elements, $total, $paginated, $limit, $offset));
    }

    /**
     * Mirrors the legacy unpaginated default: pagination is on only when `limit` is present.
     *
     * @param array<string, mixed> $query
     *
     * @return array{paginated: bool, limit: int, offset: int}
     */
    public static function parsePagination(array $query): array
    {
        $limit = $query['limit'] ?? null;

        return [
            'paginated' => null !== $limit,
            'limit' => max(1, min(self::MAX_LIMIT, (int) ($limit ?? self::DEFAULT_LIMIT))),
            'offset' => max(0, (int) ($query['offset'] ?? 0)),
        ];
    }

    public static function elementTitle(?string $title, int $id): string
    {
        return $title ?: 'Entry '.$id;
    }

    /**
     * @return array{id: int, title: string, type: string, status: string, url: ?string}
     */
    public static function toItem(int $id, ?string $title, string $type, ?string $status, ?string $url): array
    {
        return [
            'id' => $id,
            'title' => self::elementTitle($title, $id),
            'type' => $type,
            'status' => ucfirst((string) $status),
            'url' => $url,
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array<int|string, mixed>
     */
    public static function toPayload(array $items, int $total, bool $paginated, int $limit, int $offset): array
    {
        if (!$paginated) {
            return $items;
        }

        return ['items' => $items, 'total' => $total, 'offset' => $offset, 'limit' => $limit];
    }

    /**
     * @return list<string> UIDs of every layout field element that holds a Freeform form field
     */
    private function formFieldUids(): array
    {
        if (Fields::getFieldsByType(FormFieldType::class)->isEmpty()) {
            return [];
        }

        // All saved layouts include Matrix entry layouts. Following Matrix fields
        // recursively repeats work and can loop on self-referencing entry types.
        $uids = [];
        foreach (Fields::getAllLayouts() as $layout) {
            foreach ($layout->getCustomFieldElements() as $customField) {
                if ($customField->getField() instanceof FormFieldType) {
                    $uids[] = $customField->uid;
                }
            }
        }

        return $uids;
    }
}
