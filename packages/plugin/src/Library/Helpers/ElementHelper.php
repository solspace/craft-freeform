<?php

namespace Solspace\Freeform\Library\Helpers;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Element\Queries\ElementQuery;
use CraftCms\Cms\Field\Data\MultiOptionsFieldData;
use CraftCms\Cms\User\Contracts\CraftUser;
use CraftCms\Cms\User\Elements\User;

use function CraftCms\Cms\craftAuth;

class ElementHelper
{
    /**
     * Unwrap Craft 6's {@see CraftUser} authenticatable model (or pass through a direct {@see User} element / mock).
     */
    public static function currentUserElement(): ?User
    {
        $identity = craftAuth()->user();
        if ($identity instanceof User) {
            return $identity;
        }

        if ($identity instanceof CraftUser) {
            return $identity->asElement();
        }

        return null;
    }

    /**
     * @param ElementInterface|object $element Element or DB option row
     */
    public static function extractFieldValue(object $element, int|string $field): mixed
    {
        $value = null;
        if (!is_numeric($field)) {
            $value = $element->{$field} ?? null;
        } elseif ($element instanceof ElementInterface) {
            $field = (int) $field;
            $customFields = $element->getFieldLayout()->getCustomFields();
            foreach ($customFields as $customField) {
                if ($customField->id === $field) {
                    $value = $element->getFieldValue($customField->handle);
                }
            }
        }

        if ($value instanceof ElementInterface) {
            return $value->title;
        }

        if ($value instanceof ElementQuery) {
            return $value->one()?->title;
        }

        if ($value instanceof MultiOptionsFieldData) {
            $options = $value->getOptions();

            $values = [];
            foreach ($options as $option) {
                if ($option->selected) {
                    $values[] = $option->label ?: $option->value;
                }
            }

            return implode(', ', $values);
        }

        if (\is_object($value)) {
            return self::normalizeExtractedValue((string) $value);
        }

        if (\is_string($value)) {
            return self::normalizeExtractedValue($value);
        }

        return $value;
    }

    private static function normalizeExtractedValue(string $value): string
    {
        $value = trim($value);

        if (str_starts_with(strtolower($value), 'mailto:')) {
            $email = substr($value, 7);

            if (str_contains($email, '?')) {
                $email = strtok($email, '?');
            }

            if (filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return $value;
    }
}
