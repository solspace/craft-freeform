<?php

namespace Solspace\Freeform\Bundles\Form\SaveForm;

use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Helpers\EncryptionHelper;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Records\SavedFormRecord;

use function CraftCms\Cms\renderString;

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
        $override = $form->getProperties()->get(self::BAG_REDIRECT, '');
        if (\is_string($override) && '' !== trim($override)) {
            // A runtime override can include request data, so expand only the supported placeholders.
            $values = ['token' => $token, 'key' => $key, 'form.handle' => $form->getHandle()];

            return preg_replace_callback(
                '/(?<!\{)(?:\{\s*(token|key|form\.handle)\s*\}|\{\{\s*(token|key|form\.handle)\s*\}\})(?!\})/',
                static fn (array $match): string => rawurlencode($values[$match[2] ?? $match[1]]),
                trim($override),
            );
        }

        $template = $form->getCurrentPage()->getButtons()->getSaveRedirectUrl();
        if ('' === trim($template)) {
            return null;
        }

        $values = ['token' => $token, 'key' => $key, 'form.handle' => $form->getHandle()];
        if (BasicTwig::isBasic($template)) {
            return FormTemplateTwig::render(SaveRedirectTwig::render($template, $values), [
                'form' => $form,
                'token' => rawurlencode($token),
                'key' => rawurlencode($key),
            ]);
        }
        if (!SaveRedirectTwig::requiresAdvancedTwig($template)) {
            return SaveRedirectTwig::render($template, $values);
        }
        if (!$form->allowsAdvancedSaveRedirectTwig()) {
            return null;
        }

        return renderString($template, ['form' => $form, 'token' => $token, 'key' => $key]);
    }

    public static function isLoaded(Form $form): bool
    {
        return $form->getProperties()->get(self::BAG_KEY_LOADED, false);
    }

    public static function getTokens(Form $form): array
    {
        $savedSession = $form->getProperties()->get(self::BAG_KEY_SAVED_SESSION);

        $key = $savedSession[self::PROPERTY_KEY] ?? null;
        $token = $savedSession[self::PROPERTY_TOKEN] ?? null;

        return [\is_string($key) ? $key : null, \is_string($token) ? $token : null];
    }

    public static function getLoadedRecord(Form $form, ?string $key, ?string $token): ?SavedFormRecord
    {
        if (!self::isLoaded($form) || !$key || !$token) {
            return null;
        }

        $record = SavedFormRecord::findOne(['formId' => $form->getId(), 'token' => $token]);

        // In-progress form state can carry a loaded flag from an older release.
        return $record && null !== self::decodePayload($record, $key) ? $record : null;
    }

    public static function decodePayload(SavedFormRecord $record, string $key): ?array
    {
        $decrypted = EncryptionHelper::decryptByKey(SaveForm::getEncryptionKey($key), $record->payload);
        $data = json_decode($decrypted, true);
        if (!\is_array($data['properties'] ?? null) || !\is_array($data['attributes'] ?? null)) {
            return null;
        }

        return $data;
    }

    public static function stripResumeCredentials(string $url): string
    {
        [$withoutFragment, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        [$base, $query] = array_pad(explode('?', $withoutFragment, 2), 2, null);
        if (null === $query) {
            return $url;
        }

        $hasResumeToken = false;
        $parameters = [];
        foreach (explode('&', $query) as $parameter) {
            $name = urldecode(explode('=', $parameter, 2)[0]);
            $name = explode('[', ltrim($name), 2)[0];
            $hasResumeToken = $hasResumeToken || self::QUERY_TOKEN === $name;
            if (self::QUERY_TOKEN !== $name && self::QUERY_KEY !== $name) {
                $parameters[] = $parameter;
            }
        }

        if (!$hasResumeToken) {
            return $url;
        }

        $query = implode('&', $parameters);

        return $base.('' === $query ? '' : '?'.$query).(null === $fragment ? '' : '#'.$fragment);
    }
}
