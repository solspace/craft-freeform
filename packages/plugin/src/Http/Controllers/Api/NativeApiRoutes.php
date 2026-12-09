<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Support\Env;

/**
 * Transition switch for native Craft 6 Freeform JSON/API routes.
 *
 * Native controllers are always mounted under {@see PARALLEL_PREFIX} for side-by-side smoke tests.
 * With native API on (default on Craft 6; set `FREEFORM_NATIVE_API=0` to roll back) matching public
 * paths are also registered at the Yii UrlManager URLs (headless {@see REAL_PREFIX}, tokens,
 * submit/validate/quick-save/queue/embed/files, plugin.js/plugin.css/embed.js), and Freeform skips
 * the corresponding Yii UrlManager rules where a native twin exists.
 */
final class NativeApiRoutes
{
    public const ENV_FLAG = 'FREEFORM_NATIVE_API';

    /** Always-on parallel mount for side-by-side smoke. */
    public const PARALLEL_PREFIX = 'freeform/api/native';

    /** Real public API prefix for remounted headless routes when native API is on. */
    public const REAL_PREFIX = 'freeform/api';

    /** Real public CSRF token path (Yii UrlManager: `freeform/tokens` → `api/tokens`). */
    public const REAL_TOKENS_PATH = 'freeform/tokens';

    /** Real public form submit path (Yii: `freeform/submit`). */
    public const REAL_SUBMIT_PATH = 'freeform/submit';

    /** Real public validate path (Yii: `freeform/validate` → submit twin). */
    public const REAL_VALIDATE_PATH = 'freeform/validate';

    /** Real public quick-save path (Craft action `freeform/submit/quick-save`). */
    public const REAL_QUICK_SAVE_PATH = 'freeform/submit/quick-save';

    /** Real public queue ping path (Yii: `freeform/queue/ping`). */
    public const REAL_QUEUE_PING_PATH = 'freeform/queue/ping';

    /** Real public embed path prefix (Yii: `freeform/embed/<handle>`). */
    public const REAL_EMBED_PREFIX = 'freeform/embed';

    /** Real public drag-and-drop files path prefix (Yii: `freeform/files*`). */
    public const REAL_FILES_PREFIX = 'freeform/files';

    /** Real public plugin.js proxy (Yii: `freeform/plugin.js` → resources/plugin-js). */
    public const REAL_PLUGIN_JS_PATH = 'freeform/plugin.js';

    /** Real public plugin.css proxy (Yii: `freeform/plugin.css` → resources/plugin-css). */
    public const REAL_PLUGIN_CSS_PATH = 'freeform/plugin.css';

    /** Real public embed.js proxy (Yii: `freeform/embed.js` → resources/embed-js). */
    public const REAL_EMBED_JS_PATH = 'freeform/embed.js';

    public static function isEnabled(): bool
    {
        $value = \class_exists(Env::class) ? Env::get(self::ENV_FLAG) : getenv(self::ENV_FLAG);
        if (false === $value || null === $value || '' === $value) {
            return true;
        }

        return filter_var($value, \FILTER_VALIDATE_BOOLEAN);
    }
}
