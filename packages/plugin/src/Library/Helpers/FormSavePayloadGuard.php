<?php

namespace Solspace\Freeform\Library\Helpers;

use Solspace\Freeform\Library\Exceptions\FormSaveRejectedException;

/**
 * Framework-free validation applied to a form-builder save payload before the persist events run.
 *
 * Extracted verbatim from Yii `controllers/api/FormsController::post()` so both the Yii and the
 * native Laravel controller share one implementation. Pure: it only touches the
 * decoded payload, an admin flag and a lazy lookup of the already-stored general settings.
 */
final class FormSavePayloadGuard
{
    public const PREVIEW_URL_KEYS = ['previewCssUrls', 'previewJsUrls'];

    /**
     * Applies the preview-asset and HTML-embed rules to the payload (the payload is mutated, as before).
     *
     * @param null|\stdClass          $data                  decoded request body
     * @param bool                    $isAdmin               is the current user a Craft administrator
     * @param null|callable():?object $existingGeneralLoader lazily returns the stored general settings of the form being edited (null for new forms)
     *
     * @return null|array error payload to return with a 400 status, or null when the payload may be persisted
     *
     * @throws FormSaveRejectedException when the user may not make the requested change (403) or the payload is malformed (400)
     */
    public static function guard(?\stdClass $data, bool $isAdmin, ?callable $existingGeneralLoader = null): ?array
    {
        $loaded = false;
        $existingGeneral = null;
        $loadExisting = static function () use (&$loaded, &$existingGeneral, $existingGeneralLoader): ?object {
            if (!$loaded) {
                $loaded = true;
                $existingGeneral = $existingGeneralLoader ? $existingGeneralLoader() : null;
            }

            return $existingGeneral;
        };

        $general = self::general($data);
        if (\is_object($general)) {
            $errors = self::guardPreviewUrls($general, $isAdmin, $loadExisting);
            if (null !== $errors) {
                return $errors;
            }

            if ($isAdmin && property_exists($general, 'allowHtmlEmbeds') && !\is_bool($general->allowHtmlEmbeds)) {
                return ['errors' => ['form' => ['general' => ['allowHtmlEmbeds' => ['Choose whether to allow HTML embeds.']]]]];
            }
        }

        // Enabling the embed creates a public URL. Form editors can continue
        // editing an enabled form, but only a Craft admin may change this flag.
        if (!$isAdmin) {
            $general = self::general($data);
            if (!\is_object($general)) {
                throw FormSaveRejectedException::badRequest('Form settings are required');
            }

            self::guardHtmlEmbeds($general, $loadExisting);
        }

        return null;
    }

    /**
     * Preview CSS/JS URLs: only admins may change them, and every value must parse.
     *
     * @param callable():?object $loadExisting
     */
    public static function guardPreviewUrls(\stdClass $general, bool $isAdmin, callable $loadExisting): ?array
    {
        foreach (self::PREVIEW_URL_KEYS as $key) {
            $existing = $loadExisting()?->{$key} ?? '';
            $value = $general->{$key} ?? $existing;
            if (!$isAdmin && $value !== $existing) {
                throw FormSaveRejectedException::forbidden('Only a Craft administrator can change preview asset URLs');
            }

            try {
                if (!\is_string($value)) {
                    throw new \InvalidArgumentException('Enter asset URLs as text, one per line.');
                }
                PreviewAssetHelper::parse($value);
            } catch (\InvalidArgumentException $exception) {
                return ['errors' => ['form' => ['general' => [$key => [$exception->getMessage()]]]]];
            }

            $general->{$key} = $value;
        }

        return null;
    }

    /**
     * Non-admins can never change `allowHtmlEmbeds`; the stored value is forced back onto the payload.
     *
     * @param callable():?object $loadExisting
     */
    public static function guardHtmlEmbeds(\stdClass $general, callable $loadExisting): void
    {
        $existing = $loadExisting()?->allowHtmlEmbeds ?? false;

        if (isset($general->allowHtmlEmbeds) && $general->allowHtmlEmbeds !== $existing) {
            throw FormSaveRejectedException::forbidden('Only a Craft administrator can change HTML embed access');
        }

        $general->allowHtmlEmbeds = $existing;
    }

    private static function general(?\stdClass $data): mixed
    {
        $form = $data?->form ?? null;
        $settings = \is_object($form) ? ($form->settings ?? null) : null;

        return \is_object($settings) ? ($settings->general ?? null) : null;
    }
}
