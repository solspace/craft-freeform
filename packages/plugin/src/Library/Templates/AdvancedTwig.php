<?php

namespace Solspace\Freeform\Library\Templates;

use craft\web\Request;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Models\Settings;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;

final class AdvancedTwig
{
    public const ATTRIBUTE = 'allowAdvancedTwig';
    public const DELEGATED_EDITING = 'allowDelegatedAdvancedTwigEditing';
    public const EDIT_DENIED = 'You don’t have permission to make this change. Ask an admin to make the edit or give you editing access.';

    public static function canChange(Request $request): bool
    {
        return $request->getIsCpRequest() && \Craft::$app->getUser()->getIsAdmin();
    }

    public static function canEditSource(?Settings $settings = null): bool
    {
        return (\Craft::$app?->getUser()->getIsAdmin() ?? false)
            || ($settings ?? Freeform::getInstance()->settings->getSettingsModel())->allowDelegatedAdvancedTwigEditing;
    }

    public static function requireSourceAccess(bool $advanced): void
    {
        if ($advanced && !self::canEditSource()) {
            throw new ForbiddenHttpException(Freeform::t(self::EDIT_DENIED));
        }
    }

    public static function containsTwig(mixed $value): bool
    {
        if (\is_array($value) || \is_object($value)) {
            foreach ((array) $value as $key => $item) {
                if (self::containsTwig($key) || self::containsTwig($item)) {
                    return true;
                }
            }

            return false;
        }

        return \is_string($value) && 1 === preg_match('/\{[{%#]/', $value);
    }

    public static function sourceChanged(mixed $saved, mixed $requested): bool
    {
        return self::normalizeSource($saved) !== self::normalizeSource($requested);
    }

    public static function requestedChange(Request $request, array $post): ?bool
    {
        if (!\array_key_exists('advancedTwig', $post)) {
            return null;
        }

        if (!self::canChange($request)) {
            throw new ForbiddenHttpException(Freeform::t('Only admins can change advanced Twig.'));
        }

        return match ($post['advancedTwig']) {
            true, 1, '1' => true,
            false, 0, '0', '' => false,
            default => throw new BadRequestHttpException(Freeform::t('Choose whether to allow advanced Twig.')),
        };
    }

    private static function normalizeSource(mixed $value): mixed
    {
        if (\is_array($value) || \is_object($value)) {
            $value = array_map(self::normalizeSource(...), (array) $value);
            ksort($value);

            return $value;
        }

        return \is_string($value) ? str_replace(["\r\n", "\r"], "\n", $value) : ($value ?? '');
    }
}
