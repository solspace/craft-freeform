<?php

namespace Solspace\Freeform\Bundles\Fields;

use Solspace\Freeform\Fields\Implementations\Pro\DatetimeField;
use Solspace\Freeform\Fields\Implementations\Pro\SignatureField;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Models\Eloquent\EloquentReadGate;
use Solspace\Freeform\Models\Eloquent\FavoriteFieldRepository;
use Solspace\Freeform\Records\FavoriteFieldRecord;
use Solspace\Freeform\Records\SoftFavoriteFieldRecord;

class FavoritesProvider
{
    /** Craft 6 Eloquent read path. Lazily created. */
    private ?EloquentReadGate $eloquent = null;

    public function getFavoriteFields(): array
    {
        $favorites = [];
        foreach ($this->fetchRows() as $row) {
            $record = (object) $row;

            $properties = JsonHelper::decode($record->metadata);
            if (is_a($record->type, SignatureField::class, true) && \is_object($properties) && !isset($properties->customizeAppearance)) {
                // Older favorites retain their configured colors when reused.
                $properties->customizeAppearance = true;
            }

            if (is_a($record->type, DatetimeField::class, true)) {
                $properties = (object) DatetimeField::normalizePickerProperties((array) $properties);
            }

            $favorites[] = [
                'id' => $record->id,
                'uid' => $record->uid,
                'label' => $record->label,
                'typeClass' => $record->type,
                'properties' => $properties,
            ];
        }

        return $favorites;
    }

    /**
     * Test seam / manual override for the Eloquent reader. Pass null to re-evaluate availability.
     */
    public function setEloquentRepository(?FavoriteFieldRepository $repository): void
    {
        $this->eloquent()->set($repository);
    }

    /**
     * Favorite rows (`id`, `uid`, `label`, `type`, `metadata`, …) from the Craft 6 Eloquent repository when
     * enabled, otherwise (or when it throws) from the ActiveRecord.
     *
     * @return list<array<string, mixed>>
     */
    private function fetchRows(): array
    {
        [$resolved, $rows] = $this->eloquent()->attempt(
            static fn (FavoriteFieldRepository $repository): array => $repository->allRows(),
            __METHOD__,
        );

        if ($resolved) {
            return $rows;
        }

        $rows = [];
        $records = FavoriteFieldRecord::softAvailable()
            ? SoftFavoriteFieldRecord::find()->all()
            : FavoriteFieldRecord::find()->all();
        foreach ($records as $record) {
            $rows[] = [
                'id' => $record->id,
                'uid' => $record->uid,
                'label' => $record->label,
                'type' => $record->type,
                'metadata' => $record->metadata,
            ];
        }

        return $rows;
    }

    /**
     * @return EloquentReadGate<FavoriteFieldRepository>
     */
    private function eloquent(): EloquentReadGate
    {
        return $this->eloquent ??= new EloquentReadGate(
            FavoriteFieldRepository::isAvailable(...),
            static fn (): FavoriteFieldRepository => new FavoriteFieldRepository(),
        );
    }
}
