<?php

namespace Solspace\Freeform\Library\Persistence;

use CraftCms\Cms\Element\Element;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as BaseQueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Solspace\Freeform\Library\Database\SoftSchema;

/**
 * Yii ActiveQuery-shaped wrapper over an Eloquent builder for SoftRecord callers.
 *
 * @template T of SoftRecord
 */
final class SoftRecordQuery
{
    private ?string $fromAlias = null;

    private ?string $indexBy = null;

    private bool $asArray = false;

    private bool $hasJoins = false;

    /** @var list<string> */
    private array $with = [];

    /** @param class-string<T> $modelClass */
    public function __construct(
        private Builder $query,
        private string $modelClass,
        ?string $indexBy = null,
    ) {
        $this->indexBy = $indexBy;
    }

    public function getBaseQuery(): BaseQueryBuilder
    {
        return $this->query->getQuery();
    }

    public function alias(string $alias): self
    {
        $table = $this->query->getModel()->getTable();
        $this->fromAlias = $alias;
        $this->query->from($table.' as '.$alias);

        return $this;
    }

    /**
     * @param array<int|string, string>|string $tables
     */
    public function from(array|string $tables): self
    {
        $tableSpec = \is_array($tables) ? (string) reset($tables) : $tables;
        [$table, $alias] = self::parseTableAndAlias($tableSpec);
        $this->fromAlias = $alias;
        $this->query->from(null !== $alias ? $table.' as '.$alias : $table);

        return $this;
    }

    /**
     * @param array<int|string, mixed>|string $on
     * @param array<string, mixed>            $params
     */
    public function innerJoin(string $table, array|string $on = '', array $params = []): self
    {
        return $this->join('INNER JOIN', $table, $on, $params);
    }

    /**
     * @param array<int|string, mixed>|string $on
     * @param array<string, mixed>            $params
     */
    public function leftJoin(string $table, array|string $on = '', array $params = []): self
    {
        return $this->join('LEFT JOIN', $table, $on, $params);
    }

    /**
     * @param array<int|string, mixed>|string $on
     * @param array<string, mixed>            $params
     */
    public function join(string $type, string $table, array|string $on = '', array $params = []): self
    {
        $this->hasJoins = true;
        [$joinTable, $alias] = self::parseTableAndAlias($table);
        $target = null !== $alias ? $joinTable.' as '.$alias : $joinTable;
        $laravelType = match (strtoupper(trim($type))) {
            'LEFT JOIN', 'LEFT' => 'left',
            'RIGHT JOIN', 'RIGHT' => 'right',
            'CROSS JOIN', 'CROSS' => 'cross',
            default => 'inner',
        };

        if (\is_string($on) && '' !== trim($on)) {
            if (preg_match('/^\s*([^\s=]+)\s*=\s*([^\s=]+)\s*$/', $on, $matches)) {
                $first = self::cleanColumn($matches[1]);
                $second = self::cleanColumn($matches[2]);
                $this->query->join($target, $first, '=', $second, $laravelType);

                return $this;
            }

            $sql = $this->translateRawSql($on);
            $this->query->join($target, static function (JoinClause $join) use ($sql, $params): void {
                $join->whereRaw($sql, $params);
            }, type: $laravelType);

            return $this;
        }

        if (\is_array($on) && [] !== $on) {
            $this->query->join($target, static function (JoinClause $join) use ($on): void {
                foreach ($on as $left => $right) {
                    $join->on(self::cleanColumn((string) $left), '=', self::cleanColumn((string) $right));
                }
            }, type: $laravelType);
        }

        return $this;
    }

    /**
     * @param null|array<int|string, mixed>|string $condition
     * @param array<string, mixed>                 $params
     */
    public function where(array|string|null $condition, array $params = []): self
    {
        $baseQuery = $this->query->getQuery();
        $baseQuery->wheres = [];
        $baseQuery->bindings['where'] = [];

        return $this->andWhere($condition, $params);
    }

    /**
     * @param null|array<int|string, mixed>|string $condition
     * @param array<string, mixed>                 $params
     */
    public function andWhere(array|string|null $condition, array $params = []): self
    {
        if (null === $condition || '' === $condition || [] === $condition) {
            return $this;
        }

        $this->applyCondition($this->query->getQuery(), $condition, $params);

        return $this;
    }

    /**
     * @param null|array<int|string, mixed>|string $condition
     * @param array<string, mixed>                 $params
     */
    public function orWhere(array|string|null $condition, array $params = []): self
    {
        if (null === $condition || '' === $condition || [] === $condition) {
            return $this;
        }

        $this->applyCondition($this->query->getQuery(), $condition, $params, 'or');

        return $this;
    }

    public function filterWhere(array $condition): self
    {
        $filtered = $this->filterCondition($condition);

        return [] === $filtered ? $this : $this->where($filtered);
    }

    public function andFilterWhere(array $condition): self
    {
        $filtered = $this->filterCondition($condition);

        return [] === $filtered ? $this : $this->andWhere($filtered);
    }

    /**
     * @param list<string>|string $columns
     */
    public function select(array|string $columns): self
    {
        $cleaned = array_map(self::cleanColumn(...), (array) $columns);
        $this->query->select($cleaned);

        return $this;
    }

    /**
     * @param list<string>|string $columns
     */
    public function addSelect(array|string $columns): self
    {
        $cleaned = array_map(self::cleanColumn(...), (array) $columns);
        $this->query->addSelect($cleaned);

        return $this;
    }

    public function distinct(bool $value = true): self
    {
        if ($value) {
            $this->query->distinct();
        }

        return $this;
    }

    public function orderBy(array|string $columns): self
    {
        $this->query->getQuery()->orders = null;

        return $this->addOrderBy($columns);
    }

    public function addOrderBy(array|string $columns): self
    {
        if (\is_string($columns)) {
            foreach (explode(',', $columns) as $part) {
                $part = trim($part);
                if ('' === $part) {
                    continue;
                }
                if (preg_match('/^(.+?)\s+(ASC|DESC)$/i', $part, $m)) {
                    $this->query->orderBy(self::cleanColumn($m[1]), strtolower($m[2]));
                } else {
                    $this->query->orderBy(self::cleanColumn($part), 'asc');
                }
            }

            return $this;
        }

        foreach ($columns as $column => $direction) {
            if (\is_int($column)) {
                $this->addOrderBy((string) $direction);

                continue;
            }
            $dir = (\SORT_DESC === $direction || 'desc' === strtolower((string) $direction)) ? 'desc' : 'asc';
            $this->query->orderBy(self::cleanColumn((string) $column), $dir);
        }

        return $this;
    }

    public function groupBy(array|string $columns): self
    {
        $cols = array_map(self::cleanColumn(...), (array) $columns);
        $this->query->groupBy(...$cols);

        return $this;
    }

    public function limit(?int $limit): self
    {
        $this->query->limit($limit);

        return $this;
    }

    public function offset(?int $offset): self
    {
        $this->query->offset($offset);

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
        $clone = clone $this;
        $clone->indexBy = $key;

        return $clone;
    }

    public function asArray(bool $value = true): self
    {
        $this->asArray = $value;

        return $this;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function column(): array
    {
        $columns = $this->query->getQuery()->columns;
        $column = (\is_array($columns) && isset($columns[0]) && \is_string($columns[0]))
            ? $columns[0]
            : 'id';

        if (str_contains($column, '.')) {
            $column = substr($column, strrpos($column, '.') + 1);
        }

        if (null !== $this->indexBy) {
            if (\is_array($columns) && !\in_array($this->indexBy, $columns, true)) {
                $this->query->addSelect($this->indexBy);
            }

            return $this->query->pluck($column, $this->indexBy)->all();
        }

        return $this->query->pluck($column)->all();
    }

    public function scalar(): mixed
    {
        $columns = $this->query->getQuery()->columns;
        if (\is_array($columns) && isset($columns[0]) && \is_string($columns[0])) {
            $col = $columns[0];
            if (str_contains($col, '.')) {
                $col = substr($col, strrpos($col, '.') + 1);
            }

            return $this->query->value($col);
        }

        $row = (array) ($this->query->getQuery()->first() ?? []);

        return $row === [] ? null : reset($row);
    }

    public function exists(): bool
    {
        return $this->query->exists();
    }

    /**
     * @return ($this->indexBy is null ? list<T|array<string, mixed>>: array<string|int, T|array<string, mixed>>)
     */
    public function all(): array
    {
        $this->ensureJoinSelect();

        if ($this->asArray) {
            $rows = $this->query->getQuery()->get()->map(static fn (object $row): array => (array) $row)->all();
            if (null !== $this->indexBy) {
                $indexed = [];
                foreach ($rows as $row) {
                    $indexed[$row[$this->indexBy] ?? ''] = $row;
                }

                return $indexed;
            }

            return $rows;
        }

        /** @var list<T> $models */
        $models = $this->query->get()->all();
        if ([] !== $models && [] !== $this->with) {
            $this->eagerLoad($models, $this->with);
        }

        if (null !== $this->indexBy) {
            $indexed = [];
            foreach ($models as $model) {
                $indexed[$model->getAttribute($this->indexBy)] = $model;
            }

            return $indexed;
        }

        return $models;
    }

    /** @return null|array<string, mixed>|T */
    public function one(): array|SoftRecord|null
    {
        $this->ensureJoinSelect();

        if ($this->asArray) {
            $row = $this->query->getQuery()->first();

            return null === $row ? null : (array) $row;
        }

        /** @var null|T $model */
        $model = $this->query->first();
        if (null !== $model && [] !== $this->with) {
            $this->eagerLoad([$model], $this->with);
        }

        return $model;
    }

    public function count(): int
    {
        return (int) $this->query->count();
    }

    /**
     * @return \Generator<int, list<T>>
     */
    public function batch(int $batchSize = 100): \Generator
    {
        $this->ensureJoinSelect();

        $offset = 0;
        while (true) {
            $chunkQuery = clone $this;
            $chunkQuery->query = clone $this->query;
            $rows = $chunkQuery->limit($batchSize)->offset($offset)->all();
            if ([] === $rows) {
                break;
            }

            yield $rows;
            if (\count($rows) < $batchSize) {
                break;
            }
            $offset += $batchSize;
        }
    }

    /**
     * @return \Generator<int|string, T>
     */
    public function each(int $batchSize = 100): \Generator
    {
        foreach ($this->batch($batchSize) as $rows) {
            foreach ($rows as $key => $row) {
                yield $key => $row;
            }
        }
    }

    public function applyCondition(BaseQueryBuilder $query, array|string $condition, array $params = [], string $boolean = 'and'): void
    {
        if (\is_string($condition)) {
            $query->whereRaw($this->translateRawSql($condition), $params, $boolean);

            return;
        }

        if ([] === $condition) {
            return;
        }

        // Indexed operator format: ['like', 'col', 'val'], ['not', [..]], ['in', 'col', [..]], ['and',..]
        if (isset($condition[0]) && \is_string($condition[0])) {
            $op = strtolower($condition[0]);
            $method = 'or' === $boolean ? 'orWhere' : 'where';

            if ('and' === $op || 'or' === $op) {
                $innerBoolean = $op;
                $query->{$method}(function (BaseQueryBuilder $sub) use ($condition, $innerBoolean, $params): void {
                    $operands = \array_slice($condition, 1);
                    foreach ($operands as $idx => $operand) {
                        $bool = 0 === $idx ? 'and' : $innerBoolean;
                        if (\is_array($operand) || \is_string($operand)) {
                            $this->applyCondition($sub, $operand, $params, $bool);
                        }
                    }
                });

                return;
            }

            if ('not' === $op) {
                $operand = $condition[1] ?? [];
                if (\is_array($operand) && 1 === \count($operand) && !isset($operand[0])) {
                    $col = self::cleanColumn((string) array_key_first($operand));
                    $val = $operand[array_key_first($operand)];
                    if (null === $val) {
                        'or' === $boolean ? $query->orWhereNotNull($col) : $query->whereNotNull($col);

                        return;
                    }
                    if ($val instanceof self) {
                        'or' === $boolean ? $query->orWhereNotIn($col, $val->getBaseQuery()) : $query->whereNotIn($col, $val->getBaseQuery());

                        return;
                    }
                    if (\is_array($val)) {
                        'or' === $boolean ? $query->orWhereNotIn($col, $val) : $query->whereNotIn($col, $val);

                        return;
                    }
                    $query->{$method}($col, '!=', $val);

                    return;
                }

                $notMethod = 'or' === $boolean ? 'orWhereNot' : 'whereNot';
                $query->{$notMethod}(function (BaseQueryBuilder $sub) use ($operand, $params): void {
                    if (\is_array($operand) || \is_string($operand)) {
                        $this->applyCondition($sub, $operand, $params);
                    }
                });

                return;
            }

            if ('in' === $op || 'not in' === $op) {
                $col = $condition[1] ?? '';
                $rawVals = $condition[2] ?? [];
                $vals = $rawVals instanceof self ? $rawVals->getBaseQuery() : (array) $rawVals;
                $inMethod = match ([$op, $boolean]) {
                    ['in', 'or'] => 'orWhereIn',
                    ['not in', 'and'] => 'whereNotIn',
                    ['not in', 'or'] => 'orWhereNotIn',
                    default => 'whereIn',
                };
                if (\is_array($col)) {
                    $col = (string) reset($col);
                }
                $query->{$inMethod}(self::cleanColumn((string) $col), $vals);

                return;
            }

            if (\in_array($op, ['like', 'not like', 'ilike', 'not ilike'], true)) {
                $col = self::cleanColumn((string) ($condition[1] ?? ''));
                $val = (string) ($condition[2] ?? '');
                $escapeWrap = $condition[3] ?? true;
                if (false !== $escapeWrap && !str_contains($val, '%') && !str_contains($val, '_')) {
                    $val = '%'.$val.'%';
                }
                $likeOp = str_contains($op, 'not') ? 'not like' : 'like';
                $query->{$method}($col, $likeOp, $val);

                return;
            }

            if ('between' === $op || 'not between' === $op) {
                $col = self::cleanColumn((string) ($condition[1] ?? ''));
                $from = $condition[2] ?? null;
                $to = $condition[3] ?? null;
                $query->whereBetween($col, [$from, $to], $boolean, 'not between' === $op);

                return;
            }

            if (\in_array($op, ['=', '!=', '<>', '<', '<=', '>', '>='], true)) {
                $col = self::cleanColumn((string) ($condition[1] ?? ''));
                $val = $condition[2] ?? null;
                if (null === $val && ('=' === $op || '!=' === $op || '<>' === $op)) {
                    if ('=' === $op) {
                        'or' === $boolean ? $query->orWhereNull($col) : $query->whereNull($col);
                    } else {
                        'or' === $boolean ? $query->orWhereNotNull($col) : $query->whereNotNull($col);
                    }

                    return;
                }
                $query->{$method}($col, $op, $val);

                return;
            }
        }

        // Hash condition: ['col1' => $val1, 'col2' => [$a, $b], 'col3' => null, 'col4' => SoftRecordQuery]
        $applyHash = static function (BaseQueryBuilder $target) use ($condition): void {
            foreach ($condition as $key => $value) {
                if (\is_int($key)) {
                    continue;
                }
                $col = self::cleanColumn((string) $key);
                if (null === $value) {
                    $target->whereNull($col);
                } elseif ($value instanceof self) {
                    $target->whereIn($col, $value->getBaseQuery());
                } elseif (\is_array($value)) {
                    $target->whereIn($col, $value);
                } else {
                    $target->where($col, $value);
                }
            }
        };

        if ('or' === $boolean) {
            $query->orWhere($applyHash);
        } else {
            $applyHash($query);
        }
    }

    private function filterCondition(array $condition): array
    {
        if (isset($condition[0]) && \is_string($condition[0])) {
            $op = strtolower($condition[0]);
            if (\in_array($op, ['in', 'not in', 'like', 'not like', '=', '!=', '<>', '<', '<=', '>', '>='], true)) {
                $val = $condition[2] ?? null;

                return $this->isEmpty($val) ? [] : $condition;
            }

            return $condition;
        }

        $result = [];
        foreach ($condition as $key => $value) {
            if (!$this->isEmpty($value)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function isEmpty(mixed $value): bool
    {
        return null === $value || [] === $value || (\is_string($value) && '' === trim($value));
    }

    private function ensureJoinSelect(): void
    {
        if (!$this->hasJoins || null !== $this->query->getQuery()->columns) {
            return;
        }

        $prefixTable = $this->fromAlias ?? $this->query->getModel()->getTable();
        $this->query->select([$prefixTable.'.*']);
    }

    /**
     * Batch eager-load dot-separated Yii relation paths (e.g. 'rule.conditions.field').
     *
     * @param list<SoftRecord> $models
     * @param list<string>     $paths
     */
    private function eagerLoad(array $models, array $paths): void
    {
        if ([] === $models || [] === $paths) {
            return;
        }

        $grouped = [];
        foreach ($paths as $path) {
            $parts = explode('.', $path, 2);
            $head = $parts[0];
            $tail = $parts[1] ?? null;
            $grouped[$head] ??= [];
            if (null !== $tail) {
                $grouped[$head][] = $tail;
            }
        }

        $probe = $models[0];
        foreach ($grouped as $name => $nestedPaths) {
            $getter = 'get'.ucfirst($name);
            if (!method_exists($probe, $getter)) {
                continue;
            }

            $descriptor = $probe->{$getter}();
            if (!$descriptor instanceof SoftRelationQuery) {
                continue;
            }

            [$relatedCol, $localCol] = $descriptor->linkPair();
            $relatedClass = $descriptor->getRelatedClass();
            $multiple = $descriptor->isMultiple();

            $keys = [];
            foreach ($models as $model) {
                $keyVal = $model->getAttribute($localCol);
                if (null !== $keyVal && '' !== $keyVal) {
                    $keys[] = $keyVal;
                }
            }
            $keys = array_values(array_unique($keys));

            if ([] === $keys) {
                foreach ($models as $model) {
                    $model->populateRelation($name, $multiple ? [] : null);
                }

                continue;
            }

            if (is_a($relatedClass, Element::class, true)) {
                $relatedRows = $relatedClass::find()->where([$relatedCol => $keys])->all();
                $bucket = [];
                foreach ($relatedRows as $related) {
                    $bucket[$related->{$relatedCol}][] = $related;
                }
                foreach ($models as $model) {
                    $val = $model->getAttribute($localCol);
                    $matches = $bucket[$val] ?? [];
                    $model->populateRelation($name, $multiple ? $matches : ($matches[0] ?? null));
                }

                continue;
            }

            /** @var SoftRecordQuery $relQuery */
            $relQuery = $relatedClass::find()->where([$relatedCol => $keys]);
            foreach ($descriptor->getExtraWheres() as [$condition, $params]) {
                $relQuery->andWhere($condition, $params);
            }
            if ($order = $descriptor->getOrderByColumns()) {
                $relQuery->orderBy($order);
            }
            if ([] !== $nestedPaths) {
                $relQuery->with(...$nestedPaths);
            }

            /** @var list<SoftRecord> $relatedModels */
            $relatedModels = $relQuery->all();
            $bucket = [];
            foreach ($relatedModels as $related) {
                $k = $related->getAttribute($relatedCol);
                $bucket[$k][] = $related;
            }

            foreach ($models as $model) {
                $val = $model->getAttribute($localCol);
                $matches = null !== $val ? ($bucket[$val] ?? []) : [];
                $model->populateRelation($name, $multiple ? $matches : ($matches[0] ?? null));
            }
        }
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private static function parseTableAndAlias(string $spec): array
    {
        $spec = trim($spec);
        if (preg_match('/^(\S+)\s+(?:as\s+)?(\S+)$/i', $spec, $matches)) {
            return [SoftSchema::softName($matches[1]), $matches[2]];
        }

        return [SoftSchema::softName($spec), null];
    }

    private static function cleanColumn(string $column): string
    {
        $column = trim($column);
        if (str_contains($column, '{{%')) {
            $column = (string) preg_replace_callback(
                '/\{\{%([^}]+)\}\}/',
                static fn (array $m): string => $m[1],
                $column
            );
        }

        return str_replace(['[[', ']]'], '', $column);
    }

    private function translateRawSql(string $sql): string
    {
        $sql = (string) preg_replace_callback(
            '/\{\{%([^}]+)\}\}/',
            static fn (array $m): string => SoftSchema::rawName($m[1]),
            $sql
        );

        return (string) preg_replace_callback(
            '/\[\[([^\]]+)\]\]/',
            static fn (array $m): string => SoftSchema::quoteColumn($m[1]),
            $sql
        );
    }
}
