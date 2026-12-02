<?php

namespace Solspace\Freeform\Library\Models;

use Illuminate\Support\MessageBag;

/**
 * Plain-PHP error and attribute helpers shared by Freeform settings and DTO classes.
 */
trait SoftModelBag
{
    /** @var array<string, list<string>> */
    private array $_errors = [];

    public function __construct(array $config = [])
    {
        if ($config) {
            $this->setAttributes($config, false);
        }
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

        $safe = $safeOnly ? array_flip($this->safeAttributes()) : null;
        foreach ($values as $name => $value) {
            if (null !== $safe && !isset($safe[$name])) {
                continue;
            }
            if (property_exists($this, (string) $name)) {
                $this->{$name} = $value;
            }
        }
    }

    /**
     * @return list<string>
     */
    public function safeAttributes(): array
    {
        return [];
    }

    public function addError($attribute, $error = ''): void
    {
        $this->_errors[(string) $attribute][] = (string) $error;
    }

    /**
     * @param array<string, list<string>|string> $items
     */
    public function addErrors(array $items): void
    {
        foreach ($items as $attribute => $errors) {
            foreach ((array) $errors as $error) {
                $this->addError((string) $attribute, (string) $error);
            }
        }
    }

    /**
     * @param null|mixed $attribute
     *
     * @return array<string, list<string>>|list<string>
     */
    public function getErrors($attribute = null): array
    {
        if (null === $attribute) {
            return $this->_errors;
        }

        return $this->_errors[(string) $attribute] ?? [];
    }

    public function getFirstError($attribute = null): ?string
    {
        if (null === $attribute) {
            foreach ($this->_errors as $errors) {
                if ([] !== $errors) {
                    return $errors[0];
                }
            }

            return null;
        }

        return $this->_errors[(string) $attribute][0] ?? null;
    }

    public function hasErrors($attribute = null): bool
    {
        if (null === $attribute) {
            return [] !== $this->_errors;
        }

        return isset($this->_errors[(string) $attribute]);
    }

    public function errors(): MessageBag
    {
        return new MessageBag($this->_errors);
    }

    public function clearErrors($attribute = null): void
    {
        if (null === $attribute) {
            $this->_errors = [];

            return;
        }

        unset($this->_errors[(string) $attribute]);
    }
}
