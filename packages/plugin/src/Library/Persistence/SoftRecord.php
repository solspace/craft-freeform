<?php

namespace Solspace\Freeform\Library\Persistence;

use CraftCms\Cms\Shared\BaseModel;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;

/**
 * Native Craft 6 Eloquent Record base backed by {@see BaseModel} with Yii ActiveRecord compatibility.
 */
abstract class SoftRecord extends BaseModel
{
    /** @var array<string, list<string>> */
    private array $softErrors = [];

    /** @var array<string, bool> */
    private static array $uidColumnCache = [];

    /** @var array<string, bool> */
    private static array $timestampColumnCache = [];

    #[\Override]
    public function __get($key)
    {
        if ('isNewRecord' === $key) {
            return !$this->exists;
        }

        if ($this->relationLoaded($key)) {
            return $this->getRelation($key);
        }

        $getter = 'get'.ucfirst((string) $key);
        if (!\array_key_exists($key, $this->attributes)
            && !\in_array((string) $key, $this->safeAttributes(), true)
            && method_exists($this, $getter)) {
            $result = $this->{$getter}();
            if ($result instanceof SoftRelationQuery) {
                $resolved = $result->resolve();
                $this->setRelation($key, $resolved);

                return $resolved;
            }
        }

        return parent::__get($key);
    }

    #[\Override]
    public static function resolveConnection($connection = null)
    {
        if (null === static::$resolver && \function_exists('app') && app()->bound('db')) {
            static::setConnectionResolver(app('db'));
            if (null === static::$dispatcher && app()->bound('events')) {
                static::setEventDispatcher(app('events'));
            }
        }

        return parent::resolveConnection($connection);
    }

    public static function isSupported(): bool
    {
        return EloquentFlags::isSupported();
    }

    public static function envFlag(): string
    {
        return EloquentFlags::ENV_ALL;
    }

    public static function isAvailable(): bool
    {
        return EloquentFlags::isAvailable(static::envFlag());
    }

    /**
     * Yii-token table name (`{{%freeform_…}}`). Concrete Record subclasses override this constant/method.
     */
    public static function tableName(): string
    {
        return '{{%'.(new static())->getTable().'}}';
    }

    #[\Override]
    public function getTable(): string
    {
        if (null !== $this->table) {
            return $this->table;
        }

        $reflection = new \ReflectionMethod(static::class, 'tableName');
        if ($reflection->getDeclaringClass()->getName() !== self::class) {
            return SoftSchema::softName(static::tableName());
        }

        return parent::getTable();
    }

    public static function find(): SoftRecordQuery
    {
        return new SoftRecordQuery(static::query(), static::class);
    }

    /**
     * @param null|array<int|string, mixed>|int|string $condition
     */
    public static function findOne(array|int|string|null $condition = null): ?static
    {
        if (null === $condition || '' === $condition) {
            return static::query()->first();
        }

        if (\is_int($condition) || (\is_string($condition) && !str_contains($condition, '='))) {
            return static::query()->where((new static())->getKeyName(), $condition)->first();
        }

        if (\is_string($condition)) {
            return static::query()->whereRaw($condition)->first();
        }

        return static::find()->where($condition)->one();
    }

    /**
     * @param null|array<int|string, mixed>|string $condition
     *
     * @return list<static>
     */
    public static function findAll(array|string|null $condition = null): array
    {
        return static::find()->where($condition)->all();
    }

    /**
     * @param null|array<int|string, mixed>|string $condition
     * @param array<string, mixed>                 $params
     */
    public static function deleteAll(array|string|null $condition = null, array $params = []): int
    {
        $query = static::find();
        if (null !== $condition && '' !== $condition && [] !== $condition) {
            $query->where($condition, $params);
        }

        $builder = static::query();
        if (null !== $condition && '' !== $condition && [] !== $condition) {
            $query->applyCondition($builder->getQuery(), $condition, $params);
        }

        return (int) $builder->delete();
    }

    /**
     * @param array<string, mixed>                 $attributes
     * @param null|array<int|string, mixed>|string $condition
     * @param array<string, mixed>                 $params
     */
    public static function updateAll(array $attributes, array|string|null $condition = null, array $params = []): int
    {
        $builder = static::query();
        if (null !== $condition && '' !== $condition && [] !== $condition) {
            static::find()->applyCondition($builder->getQuery(), $condition, $params);
        }

        return (int) $builder->update($attributes);
    }

    #[\Override]
    public function hasOne($related, $foreignKey = null, $localKey = null)
    {
        if (\is_array($foreignKey)) {
            return new SoftRelationQuery($this, (string) $related, $foreignKey, false);
        }

        return parent::hasOne($related, $foreignKey, $localKey);
    }

    #[\Override]
    public function hasMany($related, $foreignKey = null, $localKey = null)
    {
        if (\is_array($foreignKey)) {
            return new SoftRelationQuery($this, (string) $related, $foreignKey, true);
        }

        return parent::hasMany($related, $foreignKey, $localKey);
    }

    public function populateRelation(string $name, mixed $value): void
    {
        $this->setRelation($name, $value);
    }

    public function getIsNewRecord(): bool
    {
        return !$this->exists;
    }

    public function setIsNewRecord(bool $value): void
    {
        $this->exists = !$value;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOldAttributes(): array
    {
        return $this->getOriginal();
    }

    /**
     * @param null|list<string> $names
     *
     * @return array<string, mixed>
     */
    public function getDirtyAttributes(?array $names = null): array
    {
        $dirty = $this->getDirty();
        if (null !== $names) {
            return array_intersect_key($dirty, array_flip($names));
        }

        return $dirty;
    }

    public function isAttributeChanged(string $name, bool $identical = true): bool
    {
        unset($identical);

        return $this->isDirty($name);
    }

    #[\Override]
    public function newFromBuilder($attributes = [], $connection = null)
    {
        $model = parent::newFromBuilder($attributes, $connection);
        $model->afterFind();

        return $model;
    }

    public function afterFind(): void {}

    public function beforeValidate(): bool
    {
        return true;
    }

    public function afterValidate(): void {}

    public function beforeSave($insert): bool
    {
        return true;
    }

    public function afterSave($insert, $changedAttributes): void {}

    /**
     * @return list<array<int|string, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function safeAttributes(): array
    {
        $attrs = [];
        foreach ($this->rules() as $rule) {
            foreach ((array) ($rule[0] ?? []) as $attr) {
                $attrs[(string) $attr] = true;
            }
        }

        return array_keys($attrs);
    }

    /**
     * @param null|list<string>|string $attributeNames
     */
    public function validate(array|string|null $attributeNames = null, bool $clearErrors = true): bool
    {
        if ($clearErrors) {
            $this->clearErrors();
        }

        if (!$this->beforeValidate()) {
            return false;
        }

        $only = null === $attributeNames ? null : array_map('strval', (array) $attributeNames);

        foreach ($this->rules() as $rule) {
            if (isset($rule['when']) && \is_callable($rule['when']) && !$rule['when']($this)) {
                continue;
            }

            $attrs = array_map('strval', (array) ($rule[0] ?? []));
            $validator = $rule[1] ?? null;
            if (!\is_string($validator)) {
                continue;
            }
            if (null !== $only) {
                $attrs = array_values(array_intersect($attrs, $only));
            }
            if ([] === $attrs) {
                continue;
            }

            if ('unique' === $validator) {
                $this->validateUniqueRule($attrs, $rule);

                continue;
            }

            $skipOnEmpty = (bool) ($rule['skipOnEmpty'] ?? true);

            foreach ($attrs as $attribute) {
                $value = $this->getAttribute($attribute);
                $isEmpty = null === $value || '' === $value || [] === $value;

                if ('required' === $validator) {
                    if ($isEmpty) {
                        $this->addError($attribute, (string) ($rule['message'] ?? \sprintf('%s cannot be blank.', $attribute)));
                    }

                    continue;
                }

                if ('default' === $validator) {
                    if ($isEmpty) {
                        $this->setAttribute($attribute, $rule['value'] ?? null);
                    }

                    continue;
                }

                if ('safe' === $validator) {
                    continue;
                }

                if ($skipOnEmpty && $isEmpty) {
                    continue;
                }

                if ('trim' === $validator) {
                    $this->setAttribute($attribute, trim((string) $value));

                    continue;
                }

                if ('match' === $validator) {
                    $pattern = (string) ($rule['pattern'] ?? '');
                    if ('' !== $pattern && 1 !== preg_match($pattern, (string) $value)) {
                        $this->addError($attribute, (string) ($rule['message'] ?? \sprintf('%s is invalid.', $attribute)));
                    }

                    continue;
                }

                if ('integer' === $validator) {
                    if (false === filter_var($value, \FILTER_VALIDATE_INT)) {
                        $this->addError($attribute, (string) ($rule['message'] ?? \sprintf('%s must be an integer.', $attribute)));
                    }

                    continue;
                }

                if ('number' === $validator) {
                    if (!is_numeric($value)) {
                        $this->addError($attribute, (string) ($rule['message'] ?? \sprintf('%s must be a number.', $attribute)));
                    }

                    continue;
                }

                if ('boolean' === $validator) {
                    if (!\in_array($value, [true, false, 0, 1, '0', '1'], true)) {
                        $this->addError($attribute, (string) ($rule['message'] ?? \sprintf('%s must be either "1" or "0".', $attribute)));
                    }

                    continue;
                }

                if ('string' === $validator) {
                    if (!\is_string($value)) {
                        $this->addError($attribute, (string) ($rule['message'] ?? \sprintf('%s must be a string.', $attribute)));
                    }

                    continue;
                }

                if ('in' === $validator) {
                    $range = (array) ($rule['range'] ?? []);
                    if (!\in_array($value, $range, (bool) ($rule['strict'] ?? false))) {
                        $this->addError($attribute, (string) ($rule['message'] ?? \sprintf('%s is invalid.', $attribute)));
                    }

                    continue;
                }

                if (method_exists($this, $validator)) {
                    $this->{$validator}($attribute, $rule);
                }
            }
        }

        $this->afterValidate();

        return $this->errors()->isEmpty();
    }

    public function clearErrors($attribute = null): void
    {
        if (null === $attribute) {
            $this->softErrors = [];

            return;
        }

        unset($this->softErrors[(string) $attribute]);
    }

    public function addError($attribute, $error): void
    {
        $this->softErrors[(string) $attribute][] = (string) $error;
    }

    /**
     * @param null|mixed $attribute
     *
     * @return ($attribute is null ? array<string, list<string>>: list<string>)
     */
    public function getErrors($attribute = null): array
    {
        if (null === $attribute) {
            return $this->softErrors;
        }

        return $this->softErrors[(string) $attribute] ?? [];
    }

    public function errors(): MessageBag
    {
        return new MessageBag($this->softErrors);
    }

    public function hasErrors($attribute = null): bool
    {
        if (null === $attribute) {
            return [] !== $this->softErrors;
        }

        return isset($this->softErrors[(string) $attribute]);
    }

    /**
     * @return list<string>
     */
    public function getErrorSummary(bool $showAllErrors = false): array
    {
        $summary = [];
        foreach ($this->softErrors as $errors) {
            foreach ($errors as $error) {
                $summary[] = $error;
                if (!$showAllErrors) {
                    break;
                }
            }
        }

        return $summary;
    }

    /**
     * Attribute names currently on the model (Yii `attributes()` list).
     *
     * @return list<string>
     */
    public function attributes(): array
    {
        return array_keys($this->getAttributes());
    }

    /**
     * @param array<string, mixed> $values
     * @param mixed                $safeOnly
     */
    public function setAttributes($values, $safeOnly = true): void
    {
        if (!\is_array($values)) {
            return;
        }

        if ($safeOnly) {
            $safe = $this->safeAttributes();
            if ([] !== $safe) {
                $values = array_intersect_key($values, array_flip($safe));
            }
        }

        $this->forceFill($values);
    }

    /**
     * Supports both Yii AR (`save(bool $runValidation = true, $attributeNames = null)`) and
     * Eloquent (`save(array $options = [])`).
     *
     * @param array<string, mixed>|bool $runValidation
     * @param null|list<string>         $attributeNames
     */
    #[\Override]
    public function save(array|bool $runValidation = true, $attributeNames = null): bool
    {
        if (\is_array($runValidation)) {
            $this->prepareBeforeSave(!$this->exists);

            return parent::save($runValidation);
        }

        if ($runValidation && !$this->validate($attributeNames)) {
            return false;
        }

        $insert = !$this->exists;
        if (!$this->beforeSave($insert)) {
            return false;
        }

        $dirty = $this->getDirty();
        $this->prepareBeforeSave($insert);

        try {
            $saved = parent::save();
        } catch (\Throwable) {
            return false;
        }

        if ($saved) {
            $this->afterSave($insert, $dirty);
        }

        return $saved;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function instantiate(array $row): static
    {
        unset($row);

        return new static();
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function populateRecord(self $record, array $row): void
    {
        $key = $record->getKeyName();
        $record->forceFill($row);
        $record->exists = \array_key_exists($key, $row) && null !== $row[$key] && '' !== $row[$key];
        if ($record->exists) {
            $record->setAttribute($key, $row[$key]);
        }
        $record->syncOriginal();
        $record->clearErrors();
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $record = static::instantiate($row);
        static::populateRecord($record, $row);
        $record->afterFind();

        return $record;
    }

    /**
     * Apply a plain DB row onto an existing SoftRecord (Eloquent equivalent of AR populate + afterFind).
     *
     * @param array<string, mixed> $row
     */
    public static function hydrateFromRow(self $record, array $row): void
    {
        static::populateRecord($record, $row);
        $record->afterFind();
    }

    /**
     * @param list<string>             $attrs
     * @param array<int|string, mixed> $rule
     */
    private function validateUniqueRule(array $attrs, array $rule): void
    {
        $targetAttr = $rule['targetAttribute'] ?? null;
        if (\is_array($targetAttr)) {
            $query = static::query();
            $hasValue = false;
            foreach ($targetAttr as $modelAttr => $dbCol) {
                $mAttr = \is_int($modelAttr) ? (string) $dbCol : (string) $modelAttr;
                $col = (string) $dbCol;
                $val = $this->getAttribute($mAttr);
                if (null === $val) {
                    $query->whereNull($col);
                } else {
                    $hasValue = true;
                    $query->where($col, $val);
                }
            }
            if (!$hasValue) {
                return;
            }
            if ($this->exists) {
                $query->where($this->getKeyName(), '!=', $this->getKey());
            }
            if ($query->exists()) {
                $firstAttr = $attrs[0];
                $firstVal = (string) ($this->getAttribute($firstAttr) ?? '');
                $msg = strtr(
                    (string) ($rule['message'] ?? \sprintf('%s "%s" has already been taken.', $firstAttr, $firstVal)),
                    ['{attribute}' => $firstAttr, '{value}' => $firstVal]
                );
                $this->addError($firstAttr, $msg);
            }

            return;
        }

        foreach ($attrs as $attribute) {
            $value = $this->getAttribute($attribute);
            if (null === $value || '' === $value) {
                continue;
            }
            $col = \is_string($targetAttr) ? $targetAttr : $attribute;
            $query = static::query()->where($col, $value);
            if ($this->exists) {
                $query->where($this->getKeyName(), '!=', $this->getKey());
            }
            if ($query->exists()) {
                $msg = strtr(
                    (string) ($rule['message'] ?? \sprintf('%s "%s" has already been taken.', $attribute, (string) $value)),
                    ['{attribute}' => $attribute, '{value}' => (string) $value]
                );
                $this->addError($attribute, $msg);
            }
        }
    }

    private function prepareBeforeSave(bool $insert): void
    {
        $key = $this->getKeyName();
        if ($insert && \array_key_exists($key, $this->attributes) && null === $this->attributes[$key]) {
            unset($this->attributes[$key]);
        }

        foreach ($this->attributes as $attr => $val) {
            if (\is_array($val) || $val instanceof \stdClass) {
                $this->attributes[$attr] = json_encode($val);
            }
        }

        if ($insert && empty($this->getAttribute('uid')) && $this->tableHasUid()) {
            $this->setAttribute('uid', Str::uuid()->toString());
        }

        if (!$this->tableHasTimestamps()) {
            $this->timestamps = false;
        }
    }

    private function tableHasUid(): bool
    {
        $table = $this->getTable();

        return self::$uidColumnCache[$table] ??= \in_array('uid', SoftSchema::columnNames($table), true);
    }

    private function tableHasTimestamps(): bool
    {
        $table = $this->getTable();

        return self::$timestampColumnCache[$table] ??= \in_array('dateCreated', SoftSchema::columnNames($table), true);
    }
}
