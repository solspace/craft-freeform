<?php

namespace Solspace\Freeform\Bundles\Form\SaveForm;

use Solspace\Freeform\Fields\Pro\SaveField;
use Solspace\Freeform\Library\Composer\Components\Form;

class SaveFormsHelper
{
    public const BAG_KEY_LOADED = 'savedSessionLoaded';
    public const BAG_KEY_SAVED_SESSION = 'savedSession';
    public const BAG_REDIRECT = 'savedFormRedirect';

    public const PROPERTY_KEY = 'key';
    public const PROPERTY_TOKEN = 'token';
    public const PROPERTY_URL = 'url';

    public const QUERY_TOKEN = 'session-token';
    public const QUERY_KEY = 'key';

    public static function renderConfiguredRedirectUrl(Form $form, string $token, string $key): ?string
    {
        $override = $form->getPropertyBag()->get(self::BAG_REDIRECT, '');
        if (!empty($override)) {
            // A template override may contain request data. Substitute known placeholders without invoking Twig.
            $values = ['token' => $token, 'key' => $key, 'form.handle' => $form->getHandle()];

            return preg_replace_callback(
                '/(?<!\{)(?:\{\s*(token|key|form\.handle)\s*\}|\{\{\s*(token|key|form\.handle)\s*\}\})(?!\})/',
                static fn (array $match): string => rawurlencode($values[$match[2] ?? $match[1]]),
                trim($override),
            );
        }

        foreach ($form->getCurrentPage()->getFields(SaveField::class) as $button) {
            $template = $button->getUrl();
            if (!empty($template)) {
                $variables = [
                    'form' => $form,
                    'token' => $token,
                    'key' => $key,
                ];

                return \Craft::$app->view->renderObjectTemplate($template, $variables, $variables);
            }
        }

        return null;
    }

    public static function isLoaded(Form $form): bool
    {
        return $form->getPropertyBag()->get(self::BAG_KEY_LOADED, false);
    }

    public static function getTokens(Form $form): array
    {
        $savedSession = $form->getPropertyBag()->get(self::BAG_KEY_SAVED_SESSION);

        $key = $savedSession[self::PROPERTY_KEY] ?? null;
        $token = $savedSession[self::PROPERTY_TOKEN] ?? null;

        return [$key, $token];
    }
}
