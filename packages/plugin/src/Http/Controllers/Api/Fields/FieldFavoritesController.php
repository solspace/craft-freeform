<?php

namespace Solspace\Freeform\Http\Controllers\Api\Fields;

use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Fields\FavoritesProvider;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\Api\ErrorCollection;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Models\Eloquent\FavoriteFieldRepository;
use Solspace\Freeform\Records\FavoriteFieldRecord;
use Solspace\Freeform\Records\SoftFavoriteFieldRecord;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

use function CraftCms\Cms\craftAuth;

/**
 * Native Craft 6 CP endpoints — favorite fields.
 *
 *  `GET freeform/api/native/fields/favorites` → {@see self::index()} list
 *  `POST freeform/api/native/fields/favorites` → {@see self::store()} create: 201 (empty)
 *  `POST freeform/api/native/fields/favorites/update` → {@see self::update()} body `{<id>: {label, …props}}` 204
 *  `POST freeform/api/native/fields/favorites/delete` → {@see self::destroy()} body `{id}` 204
 *
 * Mirror Yii {@see FavoritesController}: same validation messages, handle derivation, per-property
 * validators and error responses. Writes require form management and the matching Limited Users setting.
 *
 * Behaviour differences vs Yii:
 *  `delete` answers 204 (Yii returned the bare `true` from the action — a `1` body the client ignores);
 *    an unknown id is also a 204 (Yii: an empty 200).
 *  Non-array `properties` / per-id values are rejected / skipped instead of raising a PHP error.
 *
 * Eloquent writes when `FREEFORM_ELOQUENT_FAVORITES` / umbrella is on (AR validates + fallback).
 */
final class FieldFavoritesController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    private const CATEGORY = 'favorites';

    public function __construct(
        private readonly FavoritesProvider $favoritesProvider,
        private readonly PropertyProvider $propertyProvider,
        private readonly LimitedUserChecker $limitedUsers,
    ) {}

    public function index(): Response
    {
        return $this->serializedJson($this->favoritesProvider->getFavoriteFields());
    }

    public function store(Request $request): Response
    {
        $this->requireFavoritePermission('layout.favorite');
        $body = $this->body($request);

        $type = $body['typeClass'] ?? null;
        $properties = $body['properties'] ?? null;
        $label = $body['label'] ?? null;

        $errors = self::validateNewFavorite($type, $properties, $label);

        $soft = FavoriteFieldRecord::softAvailable();
        $record = $soft ? new SoftFavoriteFieldRecord() : new FavoriteFieldRecord();
        if (!$errors) {
            $record->userId = craftAuth()->id() ?: null;
            $record->label = $label;
            $record->type = $type;
            $record->metadata = self::prepareProperties($properties, $label, static fn (string $value): string => StringHelper::camelCase($value));
            self::persistFavorite($record);

            if ($record->errors()->isNotEmpty()) {
                $errors = $record->getErrorSummary(true);
            }
        }

        if ($errors) {
            return $this->apiErrorResponse(new ApiException(
                405,
                (new ErrorCollection())->add(self::CATEGORY, 'name', $errors),
            ));
        }

        return $this->emptyJson(201);
    }

    public function update(Request $request): Response
    {
        $this->requireFavoritePermission('layout.favoritesManager');
        $post = self::parseUpdatePayload($this->body($request));

        /** @var array<int, FavoriteFieldRecord|SoftFavoriteFieldRecord> $records */
        $records = (FavoriteFieldRecord::softAvailable() ? SoftFavoriteFieldRecord::find() : FavoriteFieldRecord::find())
            ->where(['id' => array_keys($post)])
            ->indexBy('id')
            ->all()
        ;

        foreach ($post as $id => $values) {
            $record = $records[$id] ?? null;
            if (!$record) {
                continue;
            }

            $record->metadata = $this->getValidatedMetadata($record, $values);
            $record->label = $values['label'] ?? '';
        }

        $errors = new ErrorCollection();
        foreach ($records as $record) {
            foreach ($record->getErrors() as $handle => $messages) {
                $errors->add($record->id, $handle, $messages);
            }
        }

        if ($errors->hasErrors()) {
            return $this->apiErrorResponse(new ApiException(400, $errors));
        }

        foreach ($records as $record) {
            self::persistFavorite($record);
        }

        return $this->emptyJson(204);
    }

    public function destroy(Request $request): Response
    {
        $this->requireFavoritePermission('layout.favoritesManager');
        $id = $this->body($request)['id'] ?? null;

        if (is_numeric($id)) {
            if (FavoriteFieldRecord::softAvailable()) {
                SoftFavoriteFieldRecord::findOne(['id' => (int) $id])?->delete();
            } elseif (FavoriteFieldRepository::isAvailable()) {
                (new FavoriteFieldRepository())->deleteById((int) $id);
            } else {
                FavoriteFieldRecord::findOne(['id' => (int) $id])?->delete();
            }
        }

        return $this->emptyJson(204);
    }

    /**
     * Same checks and messages as Yii `FavoritesController::post()`.
     *
     * @return list<string>
     */
    public static function validateNewFavorite(mixed $type, mixed $properties, mixed $label): array
    {
        $errors = [];

        if (!$type || !\is_string($type)) {
            $errors[] = 'Could not determine field type';
        }

        if (!$properties || !\is_array($properties)) {
            $errors[] = 'No properties defined';
        }

        if (!$label || !\is_string($label)) {
            $errors[] = 'Label cannot be empty';
        }

        return $errors;
    }

    /**
     * The stored metadata is the posted properties with `label` and a derived `handle` forced on.
     *
     * @param array<string, mixed>    $properties
     * @param callable(string):string $camelCase
     *
     * @return array<string, mixed>
     */
    public static function prepareProperties(array $properties, string $label, callable $camelCase): array
    {
        $properties['label'] = $label;
        $properties['handle'] = self::handleFromLabel($label, $camelCase);

        return $properties;
    }

    /**
     * @param callable(string):string $camelCase
     */
    public static function handleFromLabel(string $label, callable $camelCase): string
    {
        return (string) preg_replace('/[^a-z0-9_\-]/i', '', $camelCase($label));
    }

    /**
     * Keeps only `{<numeric id>: {…values}}` entries (Yii queried every posted key and skipped misses).
     *
     * @param array<int|string, mixed> $body
     *
     * @return array<int, array<string, mixed>>
     */
    public static function parseUpdatePayload(array $body): array
    {
        $payload = [];
        foreach ($body as $id => $values) {
            if (!is_numeric($id) || !\is_array($values)) {
                continue;
            }

            $payload[(int) $id] = $values;
        }

        return $payload;
    }

    private function requireFavoritePermission(string $setting): void
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_ACCESS);
        $permission = Freeform::PERMISSION_FORMS_MANAGE;
        if (
            !$this->limitedUsers->can($setting)
            || (!PermissionHelper::checkPermission($permission) && !PermissionHelper::checkPermission($permission.':', true))
        ) {
            throw new AccessDeniedHttpException('User is not permitted to change favorite fields.');
        }
    }

    /**
     * @param FavoriteFieldRecord|SoftFavoriteFieldRecord $record
     */
    private static function persistFavorite(object $record): void
    {
        if ($record instanceof SoftRecord) {
            $record->save();

            return;
        }

        if (!FavoriteFieldRepository::isAvailable()) {
            $record->save();

            return;
        }

        $repository = new FavoriteFieldRepository();
        $metadata = $record->metadata;
        if (\is_array($metadata)) {
            $metadata = json_encode($metadata);
        }
        $attributes = [
            'userId' => $record->userId,
            'label' => $record->label,
            'type' => $record->type,
            'metadata' => $metadata,
        ];
        $row = $record->id
            ? $repository->updateRow((int) $record->id, $attributes)
            : $repository->createRow($attributes);
        if (null === $row) {
            throw new \RuntimeException('Favorite field Eloquent write returned null.');
        }
        FavoriteFieldRecord::hydrateFromRow($record, $row);
    }

    /**
     * @param FavoriteFieldRecord|SoftFavoriteFieldRecord $record
     * @param array<string, mixed>                        $values
     *
     * @return array<string, mixed>
     */
    private function getValidatedMetadata(object $record, array $values): array
    {
        $properties = $this->propertyProvider->getEditableProperties($record->type);

        $metadata = [];
        foreach ($properties as $property) {
            $handle = $property->handle;
            $value = $values[$handle] ?? null;

            foreach ($property->validators as $validator) {
                foreach ($validator->validate($value) as $error) {
                    $record->addError($handle, $error);
                }
            }

            $metadata[$handle] = $value;
        }

        return $metadata;
    }
}
