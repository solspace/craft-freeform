<?php

/**
 * Example Craft config for Freeform headless API (alpha).
 * Copy relevant sections into config/freeform.php in your Craft project.
 */
return [
    'headless' => [
        // Optional override for Freeform → Settings → General → Enable Headless API.
        // The API is off by default and headless endpoints return 404 when disabled.
        'enabled' => true,

        // Merged with per-form and per-profile origins for CORS (supports `*` wildcards).
        'allowedOrigins' => [
            'http://localhost:3000',
            'https://*.example.com',
        ],

        // Optional overrides keyed by form handle. A listed form uses these flags
        // (omitted flags default to false). Other forms use Settings → General
        // → Public Headless Access, which defaults to off. Grant Manage Headless
        // Access to editors who may publish forms they already manage.
        'forms' => [
            'contact' => [
                'exposeManifest' => true,
                'allowSubmit' => true,
                // Optional per-form CORS override (merged with global allowedOrigins).
                'allowedOrigins' => [],
            ],
        ],

        /*
         * Submit security (read from manifest data.security):
         *
         * - CSRF: GET /freeform/tokens, send as X-CSRF-Token header (JSON) or form field (multipart).
         * - Honeypot / JS test: include empty values in submit `meta`:
         *     meta.honeypot = { name, value: "" }
         *     meta.javascriptTest = { name, value: "" }
         * - Captchas: include provider tokens in submit `meta`:
         *     meta.captchas = [{ name: "h-captcha-response", value: "..." }, ...]
         *   or meta.captcha = { name, value } for a single provider (GraphQL-compatible).
         * Disable captchas per form in CP when testing locally without provider tokens.
         */

        // Named manifest profiles (explicit, never inferred from integrations).
        // After authorizing access, trusted Craft PHP code can issue a token for
        // the current site with Craft::$container->get(
        //     \Solspace\Freeform\Services\Headless\Profile\ProfileContextToken::class,
        // )->issue('event-edit', ['eventId' => 42]);
        // Send the token as X-Freeform-Context when loading and submitting the
        // form. Use the same properties for both requests and renew the token
        // from the trusted backend after 30 minutes if the form is still open.
        'profiles' => [
            'event-edit' => [
                'form' => 'event',
                'requiresAuth' => true,
                'requiresSignedToken' => false, // Require a valid 30-minute token issued by trusted server code.
                'contextProvider' => null, // EventEditContext::class
                'allowSubmit' => true,
                'cache' => 'private, no-store',
                'allowedOrigins' => ['https://app.example.com'],
                'properties' => [
                    'eventId' => [
                        'type' => 'integer',
                        'required' => true,
                        'source' => 'query',
                    ],
                ],
            ],
        ],
    ],
];
