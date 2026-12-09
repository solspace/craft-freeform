<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Support\Env;

/**
 * Route mounting for the native CP HTML pages.
 *
 * The pages are **always** reachable under the parallel prefix `freeform/native/…` (so they can be smoke-tested
 * next to the Yii pages, which keep serving the real URLs). With native CP on (default on Craft 6;
 * set `FREEFORM_NATIVE_CP=0` to roll back) the same routes are additionally registered at the real
 * CP URLs (`freeform/forms`, `freeform/settings/statuses`, …). Laravel routes take precedence over
 * the Yii URL manager (which only runs as the CP fallback).
 */
final class NativeCpRoutes
{
    public const ENV_FLAG = 'FREEFORM_NATIVE_CP';

    /** URL prefix of the always-on parallel mount. */
    public const PARALLEL_PREFIX = 'freeform/native';

    /** Real-path mount (the Yii URLs). */
    public const REAL_PREFIX = 'freeform';

    /**
     * `freeform/forms/{path}` must not swallow reserved `duplicate|delete|reset-spam-counter` path segments
     * (reset-spam-counter is a dedicated native POST; duplicate/delete remain reserved stubs).
     */
    public const FORMS_PATH_PATTERN = '^(?!(?:duplicate|delete|reset-spam-counter)$).+$';

    /**
     * `freeform/notifications/files/{id}` (a template file name) must not swallow the Yii
     * `files/new|save|delete|duplicate` URLs.
     */
    public const NOTIFICATION_FILE_PATTERN = '^(?!(?:new|save|delete|duplicate)$)[^/]+$';

    /**
     * React integrations shell paths must not swallow OAuth authorize
     * (`freeform/integrations/{id}/authorize` → IntegrationsAuthorizeController).
     */
    public const INTEGRATIONS_PATH_PATTERN = '^(?!\d+/authorize$).+$';

    /**
     * `freeform/submissions/{formHandle}` must not swallow reserved mutation / export segments
     * (numeric edit ids use a separate `{id}` route).
     */
    public const SUBMISSIONS_HANDLE_PATTERN = '^(?!(?:export|validate-export|save|delete|set-status|undo|undo-history)$)[a-zA-Z0-9\-_]+$';

    /**
     * `freeform/spam/{formHandle}` must not swallow reserved allow/delete/block-ip segments
     * (numeric edit ids use a separate `{id}` route).
     */
    public const SPAM_HANDLE_PATTERN = '^(?!(?:allow|delete|block-ip-address)$)[a-zA-Z0-9\-_]+$';

    public static function isEnabled(): bool
    {
        $value = Env::get(self::ENV_FLAG);
        if (null === $value || '' === $value) {
            return true;
        }

        return filter_var($value, \FILTER_VALIDATE_BOOLEAN);
    }
}
