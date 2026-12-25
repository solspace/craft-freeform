<?php

namespace Solspace\Freeform\Bundles\Form\SaveForm;

use Solspace\Freeform\Fields\Pro\SaveField;
use Solspace\Freeform\Library\Composer\Components\Form;

class SaveFormsHelper
{
    const BAG_KEY_LOADED = 'savedSessionLoaded';
    const BAG_KEY_SAVED_SESSION = 'savedSession';
    const BAG_REDIRECT = 'savedFormRedirect';

    const PROPERTY_KEY = 'key';
    const PROPERTY_TOKEN = 'token';
    const PROPERTY_URL = 'url';

    public static function renderConfiguredRedirectUrl(Form $form, string $token, string $key): ?string
    {
        $override = $form->getPropertyBag()->get(self::BAG_REDIRECT, '');
        if (!empty($override)) {
            // A template override may contain request data. Substitute known placeholders without invoking Twig.
            $values = ['token' => $token, 'key' => $key, 'form.handle' => $form->getHandle()];

            return preg_replace_callback(
                '/(?<!\{)(?:\{\s*(token|key|form\.handle)\s*\}|\{\{\s*(token|key|form\.handle)\s*\}\})(?!\})/',
                static function (array $match) use ($values): string {
                    return rawurlencode($values[$match[2] ?? $match[1]]);
                },
                trim($override)
            );
        }

        /** @var SaveField[] $saveButtons */
        $saveButtons = $form->getCurrentPage()->getFields(SaveField::class);
        foreach ($saveButtons as $button) {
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
