<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Models\Eloquent;

use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use CraftCms\Cms\Support\Env;
use Illuminate\Database\Eloquent\Model;

/**
 * Feature flags for the Craft 6 Eloquent read paths.
 *
 * `FREEFORM_ELOQUENT=1` turns **every** Eloquent read/write path on (umbrella flag).
 * Each repository also has its own sibling flag (`FREEFORM_ELOQUENT_FORMS`, `…_NOTIFICATIONS`,
 *   `…_INTEGRATIONS`, `…_FIELDS`, `…_WRAPPERS`, `…_STATUSES`, `…_FORM_GROUPS`, `…_FAVORITES`,
 *   `…_PDF_TEMPLATES`, `…_LIMITED_USERS`, `…_NOTES`, `…_SAVED_FORMS`, `…_EXPORT_PROFILES`,
 *   `…_EXPORT_NOTIFICATIONS`, `…_FORM_NOTIFICATIONS`, `…_FORM_INTEGRATIONS`, `…_FORM_PAGES`,
 *   `…_FORM_LAYOUTS`, `…_FORM_SITES`, `…_FORM_TRANSLATIONS`, `…_EXPORT_SETTINGS`,
 *   `…_INTEGRATION_FIELDS`, `…_PAYMENTS`, `…_SPAM`, `…_UNFINALIZED`, `…_INTEGRATIONS_QUEUE`,
 *   `…_NOTIFICATION_LOG`, `…_FIELD_TYPE_GROUPS`, `…_RULES`, `…_AB_TESTS`).
 *   A sibling flag that is **set** (truthy or falsy) always wins over the umbrella, so
 *   `FREEFORM_ELOQUENT=1` + `FREEFORM_ELOQUENT_INTEGRATIONS=0` enables everything but integrations.
 * opt-in **writers** (same flags): form persist/layout tree/sites/translations, form
 *   integrations/notifications, integration + CRM/email-marketing field rows, notification
 *   templates/wrappers, statuses, rules, favorites, notes, PDF templates, export
 *   profiles/notifications/settings, A/B tests (+ statistics/assignments), form groups, payments,
 *   spam reasons, unfinalized files, integrations queue, notification log, field type groups.
 * Everything is off by default and always off on Craft 5 (no Eloquent / `BaseModel`).
 */
final class EloquentFlags
{
    public const ENV_ALL = 'FREEFORM_ELOQUENT';

    /**
     * Eloquent + Craft 6's BaseModel are present (false on Craft 5, where loading a model class would fatal
     * because its parent class is missing).
     */
    public static function isSupported(): bool
    {
        return class_exists(Model::class)
            && class_exists(BaseModel::class)
            && trait_exists(HasUid::class);
    }

    /**
     * Whether the given sibling flag (or, when it is unset, the umbrella flag) is enabled. Does not check
     * {@see isSupported()}.
     */
    public static function isFlagEnabled(string $siblingFlag): bool
    {
        $specific = self::read($siblingFlag);
        if (null !== $specific) {
            return $specific;
        }

        return self::read(self::ENV_ALL) ?? false;
    }

    public static function isAvailable(string $siblingFlag): bool
    {
        return self::isSupported() && self::isFlagEnabled($siblingFlag);
    }

    /**
     * Tri-state env read: null when the variable is unset/empty, otherwise its boolean value.
     */
    private static function read(string $name): ?bool
    {
        $value = Env::get($name);

        if (null === $value) {
            return null;
        }

        // `Env::get()` already turns literal "true"/"false" into booleans; an explicit false is an explicit "off".
        if (\is_bool($value)) {
            return $value;
        }

        $value = trim((string) $value);
        if ('' === $value) {
            return null;
        }

        return filter_var($value, \FILTER_VALIDATE_BOOLEAN);
    }
}
