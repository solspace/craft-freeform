<?php

namespace Solspace\Freeform\Library\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition as LaravelColumnDefinition;

class ColumnDefinition implements \Stringable
{
    private ?bool $nullable = null;
    private bool $unsigned = false;
    private bool $unique = false;
    private bool $hasDefault = false;
    private mixed $defaultValue = null;
    private ?string $after = null;
    private bool $first = false;
    private ?string $comment = null;

    public function __construct(
        private string $type,
        private ?int $length = null,
        private ?int $scale = null,
    ) {
        if ('primaryKey' === $this->type) {
            $this->nullable = false;
        } elseif ('uid' === $this->type) {
            $this->nullable = false;
            $this->hasDefault = true;
            $this->defaultValue = '0';
        }
    }

    public function __toString(): string
    {
        $parts = [
            null !== $this->length
                ? \sprintf('%s(%d)', $this->type, $this->length)
                : $this->type,
        ];

        if ($this->unsigned) {
            $parts[] = 'UNSIGNED';
        }

        if (false === $this->nullable && 'primaryKey' !== $this->type) {
            $parts[] = 'NOT NULL';
        }

        if ($this->unique) {
            $parts[] = 'UNIQUE';
        }

        return implode(' ', $parts);
    }

    public function notNull(): self
    {
        $this->nullable = false;

        return $this;
    }

    public function null(): self
    {
        $this->nullable = true;

        return $this;
    }

    public function unsigned(): self
    {
        $this->unsigned = true;

        return $this;
    }

    public function unique(): self
    {
        $this->unique = true;

        return $this;
    }

    public function defaultValue(mixed $value): self
    {
        $this->hasDefault = true;
        $this->defaultValue = $value;

        return $this;
    }

    public function after(string $column): self
    {
        $this->after = $column;

        return $this;
    }

    public function first(): self
    {
        $this->first = true;

        return $this;
    }

    public function comment(string $comment): self
    {
        $this->comment = $comment;

        return $this;
    }

    public function isUnique(): bool
    {
        return $this->unique;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getLength(): ?int
    {
        return $this->length;
    }

    public function applyToBlueprint(Blueprint $blueprint, string $name, bool $change = false): LaravelColumnDefinition
    {
        $column = match ($this->type) {
            'primaryKey' => $this->unsigned ? $blueprint->increments($name) : $blueprint->integer($name, true),
            'string' => $blueprint->string($name, $this->length ?? 255),
            'char' => $blueprint->char($name, $this->length ?? 255),
            'text' => $blueprint->text($name),
            'mediumText' => $blueprint->mediumText($name),
            'longText' => $blueprint->longText($name),
            'integer' => $blueprint->integer($name),
            'smallInteger' => $blueprint->smallInteger($name),
            'bigInteger' => $blueprint->bigInteger($name),
            'float' => $this->length !== null ? $blueprint->float($name, $this->length) : $blueprint->float($name),
            'decimal' => $blueprint->decimal($name, $this->length ?? 10, $this->scale ?? 0),
            'boolean' => $blueprint->boolean($name),
            'dateTime' => $blueprint->dateTime($name, $this->length ?? 0),
            'date' => $blueprint->date($name),
            'json' => $blueprint->json($name),
            'uid' => $blueprint->char($name, 36),
            default => throw new \InvalidArgumentException(\sprintf('Unsupported migration column type "%s".', $this->type)),
        };

        $nullable = $this->nullable ?? true;
        if ('primaryKey' !== $this->type) {
            $column->nullable($nullable);
        }

        if ($this->unsigned && !\in_array($this->type, ['primaryKey', 'string', 'char', 'text', 'mediumText', 'longText', 'boolean', 'dateTime', 'date', 'json', 'uid'], true)) {
            $column->unsigned();
        }

        if ($this->hasDefault) {
            $column->default($this->defaultValue);
        }

        if ($this->unique) {
            $column->unique();
        }

        if (null !== $this->after) {
            $column->after($this->after);
        }

        if ($this->first) {
            $column->first();
        }

        if (null !== $this->comment) {
            $column->comment($this->comment);
        }

        if ($change) {
            $column->change();
        }

        return $column;
    }
}
