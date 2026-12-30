<?php

namespace Solspace\Freeform\Library\Helpers;

use craft\helpers\UrlHelper;

class SecurityCheckupTipHelper
{
    public const DISMISSED_PREFERENCE = 'freeform:securityCheckupTipDismissed';

    public static function getConfig(): ?array
    {
        $user = \Craft::$app->getUser()->getIdentity();
        if (!$user?->admin || $user->getPreference(self::DISMISSED_PREFERENCE)) {
            return null;
        }

        return [
            'userKey' => (string) $user->id,
            'dismissUrl' => UrlHelper::actionUrl('freeform/settings/dismiss-security-checkup-tip'),
            'checkupUrl' => UrlHelper::cpUrl('freeform/settings/security-checkup'),
            'scanUrl' => UrlHelper::cpUrl('freeform/settings/security-checkup', ['tab' => 'twig-scan']),
        ];
    }
}
