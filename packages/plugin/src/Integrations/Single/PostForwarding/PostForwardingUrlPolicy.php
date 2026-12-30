<?php

namespace Solspace\Freeform\Integrations\Single\PostForwarding;

use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\IntegrationRecord;

final class PostForwardingUrlPolicy
{
    public const EDIT_DENIED = 'Only admins can change the URL while advanced forwarding destinations are enabled.';

    public static function allowsFormSave(FormIntegrationRecord $record): bool
    {
        $oldForm = (int) $record->getOldAttribute('formId');
        $oldIntegration = (int) $record->getOldAttribute('integrationId');
        $form = (int) $record->formId;
        $integration = (int) $record->integrationId;
        $sameFormIntegration = $oldForm === $form && $oldIntegration === $integration;
        $oldUrl = self::url($record->getOldAttribute('metadata'));
        $newUrl = self::url($record->metadata);

        if (($oldForm === 0 || $sameFormIntegration) && $oldUrl === $newUrl) {
            return true;
        }
        if (PermissionHelper::isAdmin()) {
            return true;
        }

        if (!$sameFormIntegration && self::hasAdvancedDestinations($oldIntegration, $oldForm)) {
            // Moving an override may also change the effective URL on the old form.
            return false;
        }
        if (!self::hasAdvancedDestinations($integration, $form)) {
            return true;
        }

        $defaults = IntegrationRecord::findOne($integration);
        $defaultUrl = self::url($defaults?->metadata) ?? '';

        return ($oldUrl ?? $defaultUrl) === ($newUrl ?? $defaultUrl);
    }

    public static function allowsDefaultSave(IntegrationRecord $record): bool
    {
        if ($record->getIsNewRecord()) {
            return true;
        }

        $oldClass = $record->getOldAttribute('class');
        if (PostForwarding::class !== $oldClass && PostForwarding::class !== $record->class) {
            return true;
        }

        $sameUrl = (self::url($record->getOldAttribute('metadata')) ?? '') === (self::url($record->metadata) ?? '');

        return ($oldClass === $record->class && $sameUrl)
            || PermissionHelper::isAdmin()
            || !self::hasAdvancedDestinations((int) $record->id);
    }

    private static function hasAdvancedDestinations(int $integration, ?int $form = null): bool
    {
        if (!$integration || 0 === $form) {
            return false;
        }

        $query = FormRecord::find()->where([FormRecord::ADVANCED_POST_FORWARDING => $integration]);
        if (null !== $form) {
            $query->andWhere(['id' => $form]);
        }

        return $query->exists();
    }

    private static function url(mixed $metadata): mixed
    {
        $values = (array) JsonHelper::decode($metadata, true);

        return \array_key_exists('url', $values) ? ($values['url'] ?? '') : null;
    }
}
