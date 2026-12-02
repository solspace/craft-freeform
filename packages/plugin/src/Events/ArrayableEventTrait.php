<?php

namespace Solspace\Freeform\Events;

/**
 * Minimal native Arrayable for Freeform events (no Yii Arrayable / ArrayableTrait).
 */
trait ArrayableEventTrait
{
    /**
     * @return array<string, \Closure|string>|list<string>
     */
    public function fields(): array
    {
        return [];
    }

    /**
     * @param list<string> $fields
     * @param list<string> $expand    Unused; kept for Yii Arrayable signature compatibility
     * @param mixed        $recursive
     */
    public function toArray(array $fields = [], array $expand = [], $recursive = true): array
    {
        $result = [];

        foreach ($this->fields() as $key => $definition) {
            $name = \is_int($key) ? $definition : $key;

            if ($fields && !\in_array('*', $fields, true) && !\in_array($name, $fields, true)) {
                continue;
            }

            if (\is_string($definition)) {
                $result[$name] = $this->getDeclaredFieldValue($definition);
            } elseif (\is_callable($definition)) {
                $result[$name] = $definition($this, $name);
            }
        }

        return $result;
    }

    protected function getDeclaredFieldValue(string $name): mixed
    {
        try {
            $property = new \ReflectionProperty($this, $name);
            if (!$property->isInitialized($this)) {
                return null;
            }

            return $property->getValue($this);
        } catch (\ReflectionException) {
            return null;
        }
    }
}
