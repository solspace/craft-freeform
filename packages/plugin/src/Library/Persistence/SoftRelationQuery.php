<?php

namespace Solspace\Freeform\Library\Persistence;

use CraftCms\Cms\Element\Element;

/**
 * Yii ActiveQuery-shaped relation descriptor/resolver for SoftRecord `hasOne`/`hasMany`.
 */
final class SoftRelationQuery
{
    /** @var array<int|string, mixed> */
    private array $wheres = [];

    /** @var array<string, mixed> */
    private array $orderBy = [];

    private ?int $limit = null;

    private ?int $offset = null;

    /** @var list<string> */
    private array $with = [];

    private ?string $indexBy = null;

    private bool $asArray = false;

    /**
     * @param array<string, string> $link [$relatedColumn => $localColumn]
     */
    public function __construct(
        private SoftRecord $owner,
        private string $relatedClass,
        private array $link,
        private bool $multiple,
    ) {}

    public function getRelatedClass(): string
    {
        return $this->relatedClass;
    }

    /**
     * @return array<string, string>
     */
    public function getLink(): array
    {
        return $this->link;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOrderByColumns(): array
    {
        return $this->orderBy;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getExtraWheres(): array
    {
        return $this->wheres;
    }

    public function orderBy(array|string $columns): self
    {
        if (\is_string($columns)) {
            $this->orderBy[$columns] = \SORT_ASC;
        } else {
            $this->orderBy = array_merge($this->orderBy, $columns);
        }

        return $this;
    }

    public function addOrderBy(array|string $columns): self
    {
        return $this->orderBy($columns);
    }

    public function where(array|string|null $condition, array $params = []): self
    {
        $this->wheres = [];

        return $this->andWhere($condition, $params);
    }

    public function andWhere(array|string|null $condition, array $params = []): self
    {
        if (null !== $condition && '' !== $condition && [] !== $condition) {
            $this->wheres[] = [$condition, $params];
        }

        return $this;
    }

    public function limit(?int $limit): self
    {
        $this->limit = $limit;

        return $this;
    }

    public function offset(?int $offset): self
    {
        $this->offset = $offset;

        return $this;
    }

    public function with(array|string ...$with): self
    {
        foreach ($with as $entry) {
            foreach ((array) $entry as $relation) {
                $this->with[] = (string) $relation;
            }
        }

        return $this;
    }

    public function indexBy(?string $key): self
    {
        $this->indexBy = $key;

        return $this;
    }

    public function asArray(bool $value = true): self
    {
        $this->asArray = $value;

        return $this;
    }

    public function resolve(): mixed
    {
        [$relatedCol, $localCol] = $this->linkPair();
        $localValue = $this->owner->getAttribute($localCol);
        if (null === $localValue || '' === $localValue) {
            return $this->multiple ? [] : null;
        }

        if (is_a($this->relatedClass, Element::class, true)) {
            $query = ($this->relatedClass)::find()->where([$relatedCol => $localValue]);

            return $this->multiple ? $query->all() : $query->one();
        }

        $query = $this->buildQuery([$relatedCol => $localValue]);

        return $this->multiple ? $query->all() : $query->one();
    }

    public function one(): mixed
    {
        $wasMultiple = $this->multiple;
        $this->multiple = false;

        try {
            return $this->resolve();
        } finally {
            $this->multiple = $wasMultiple;
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    public function all(): array
    {
        $wasMultiple = $this->multiple;
        $this->multiple = true;

        try {
            $result = $this->resolve();

            return \is_array($result) ? $result : ($result ? [$result] : []);
        } finally {
            $this->multiple = $wasMultiple;
        }
    }

    public function count(): int
    {
        [$relatedCol, $localCol] = $this->linkPair();
        $localValue = $this->owner->getAttribute($localCol);
        if (null === $localValue || '' === $localValue) {
            return 0;
        }

        return $this->buildQuery([$relatedCol => $localValue])->count();
    }

    public function exists(): bool
    {
        return $this->count() > 0;
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function linkPair(): array
    {
        $relatedCol = (string) array_key_first($this->link);
        $localCol = (string) $this->link[$relatedCol];

        return [$relatedCol, $localCol];
    }

    /**
     * @param array<string, mixed> $baseCondition
     */
    private function buildQuery(array $baseCondition): SoftRecordQuery
    {
        /** @var SoftRecordQuery $query */
        $query = ($this->relatedClass)::find()->where($baseCondition);

        foreach ($this->wheres as [$condition, $params]) {
            $query->andWhere($condition, $params);
        }
        if ($this->orderBy) {
            $query->orderBy($this->orderBy);
        }
        if (null !== $this->limit) {
            $query->limit($this->limit);
        }
        if (null !== $this->offset) {
            $query->offset($this->offset);
        }
        if ($this->with) {
            $query->with(...$this->with);
        }
        if (null !== $this->indexBy) {
            $query = $query->indexBy($this->indexBy);
        }
        if ($this->asArray) {
            $query->asArray();
        }

        return $query;
    }
}
