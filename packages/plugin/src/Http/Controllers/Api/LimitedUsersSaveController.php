<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUsersProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Models\Eloquent\LimitedUsersRepository;
use Solspace\Freeform\Records\LimitedUsersRecord;
use Solspace\Freeform\Records\SoftLimitedUsersRecord;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoints — limited users set writes.
 *
 *  `POST freeform/api/native/limited-users/{id}` (`new|\d+`) → {@see self::store()} `{id}` (200)
 *  `DELETE freeform/api/native/limited-users/{id}/delete` → {@see self::destroy()} 204
 *    (also `POST …/delete` and `DELETE limited-users/{id}`)
 *
 * Mirror Yii {@see LimitedUsersController::post()} / `actionDelete()`.
 *
 * Behaviour differences vs Yii:
 *  **New gate:** both writes require `PERMISSION_SETTINGS_ACCESS`. The Yii constructor called
 *    `checkPermission(SETTINGS_ACCESS)` and discarded the result, so anyone with CP access could write.
 *    The writes only ever come from Settings → Limited Users, so enforcing it cannot break the builder
 *    (which only reads). The GET endpoints keep the legacy "CP access only" behaviour.
 *  A failed `$record->save()` is a 400 (Yii ignored it and returned `{id: null}`).
 *  `items` that is not an array is treated as an empty set.
 *
 * SoftLimitedUsersRecord end-to-end when leaf available; else Eloquent
 * repository + AR hydrate when flag on; else Craft AR (`FREEFORM_ELOQUENT=0`).
 */
final class LimitedUsersSaveController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public const DEFAULT_NAME = 'Limited Functionality';

    public function __construct(
        private readonly LimitedUsersProvider $limitedUsersProvider,
    ) {}

    public function store(Request $request, string $id): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        $attributes = self::parseAttributes($this->body($request));
        $settings = json_encode($this->limitedUsersProvider->compileSettings($attributes['items']));

        if (LimitedUsersRecord::softAvailable()) {
            $record = 'new' === $id
                ? new SoftLimitedUsersRecord()
                : SoftLimitedUsersRecord::findOne(['id' => (int) $id]);
            if (!$record) {
                throw new NotFoundHttpException('Limited Users set not found');
            }
            $record->settings = $settings;
            $record->name = $attributes['name'];
            $record->description = $attributes['description'];
            if (!$record->validate()) {
                throw new BadRequestHttpException('Could not save the Limited Users set');
            }
            if (!$record->save(false)) {
                throw new BadRequestHttpException('Could not save the Limited Users set');
            }

            return $this->serializedJson(['id' => $record->id]);
        }

        $record = 'new' === $id ? new LimitedUsersRecord() : LimitedUsersRecord::findOne(['id' => (int) $id]);
        if (!$record) {
            throw new NotFoundHttpException('Limited Users set not found');
        }

        $record->settings = $settings;
        $record->name = $attributes['name'];
        $record->description = $attributes['description'];

        if (!$record->validate()) {
            throw new BadRequestHttpException('Could not save the Limited Users set');
        }

        if (LimitedUsersRepository::isAvailable()) {
            $repository = new LimitedUsersRepository();
            $attrs = [
                'name' => $record->name,
                'description' => $record->description,
                'settings' => $record->settings,
            ];
            $row = $record->id
                ? $repository->updateRow((int) $record->id, $attrs)
                : $repository->createRow($attrs);
            if (null === $row) {
                throw new BadRequestHttpException('Could not save the Limited Users set');
            }
            LimitedUsersRecord::hydrateFromRow($record, $row);
        } elseif (!$record->save(false)) {
            throw new BadRequestHttpException('Could not save the Limited Users set');
        }

        return $this->serializedJson(['id' => $record->id]);
    }

    public function destroy(int $id): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        if (LimitedUsersRecord::softAvailable()) {
            $record = SoftLimitedUsersRecord::findOne(['id' => $id]);
            if (!$record) {
                throw new NotFoundHttpException('Limited Users set not found');
            }
            $record->delete();

            return $this->emptyJson(204);
        }

        $record = LimitedUsersRecord::findOne(['id' => $id]);
        if (!$record) {
            throw new NotFoundHttpException('Limited Users set not found');
        }

        if (LimitedUsersRepository::isAvailable()) {
            (new LimitedUsersRepository())->deleteById($id);
        } else {
            $record->delete();
        }

        return $this->emptyJson(204);
    }

    /**
     * @param array<int|string, mixed> $body
     *
     * @return array{items: array, name: string, description: string}
     */
    public static function parseAttributes(array $body): array
    {
        $items = $body['items'] ?? [];
        $name = $body['name'] ?? self::DEFAULT_NAME;
        $description = $body['description'] ?? '';

        return [
            'items' => \is_array($items) ? $items : [],
            'name' => \is_string($name) ? $name : self::DEFAULT_NAME,
            'description' => \is_string($description) ? $description : '',
        ];
    }
}
