<?php

namespace Solspace\Freeform\Integrations\Single\PostForwarding;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\IntegrationRecord;

final class PostForwardingUrlPolicy
{
    public const EDIT_DENIED = 'Only admins can change the URL while advanced forwarding destinations are enabled.';

    public static function effectiveUrl(mixed $defaults, mixed $override): mixed
    {
        return array_replace((array) JsonHelper::decode($defaults, true), (array) JsonHelper::decode($override, true))['url'] ?? '';
    }

    public static function approvalHash(int $formId, int $integrationId, mixed $source): ?string
    {
        if (!\is_string($source) || '' === trim($source)) {
            return null;
        }

        return hash('sha256', $formId.':'.$integrationId.':'.$source);
    }

    public static function isApproved(int $formId, int $integrationId, ?int $approvedIntegration, ?string $approval, mixed $source): bool
    {
        return $approvedIntegration === $integrationId
            && null !== $approval
            && self::approvalHash($formId, $integrationId, $source) === $approval;
    }

    public static function allowsDefaultSave(IntegrationRecord $record): bool
    {
        if ($record->getIsNewRecord() || PermissionHelper::isAdmin()) {
            return true;
        }

        $old = $record->getOldAttributes();
        if (PostForwarding::class !== ($old['class'] ?? null) && PostForwarding::class !== $record->class) {
            return true;
        }

        if ($record->class === $old['class'] && self::effectiveUrl($record->metadata, null) === self::effectiveUrl($old['metadata'] ?? null, null)) {
            return true;
        }

        return !DB::table(FormRecord::TABLE_STD)
            ->where(FormRecord::ADVANCED_POST_FORWARDING, $record->id)
            ->whereNotNull(FormRecord::POST_FORWARDING_APPROVAL_HASH)
            ->exists()
        ;
    }

    public static function allowsFormSave(FormIntegrationRecord $record): bool
    {
        if (PermissionHelper::isAdmin()) {
            return true;
        }

        $old = $record->getOldAttributes();
        $oldFormId = (int) ($old['formId'] ?? 0);
        $oldIntegrationId = (int) ($old['integrationId'] ?? 0);
        $formId = (int) $record->formId;
        $integrationId = (int) $record->integrationId;
        $moved = $oldFormId && ($oldFormId !== $formId || $oldIntegrationId !== $integrationId);
        $oldUrl = (array) JsonHelper::decode($old['metadata'] ?? null, true);
        $newUrl = (array) JsonHelper::decode($record->metadata, true);
        if (!$moved && ($oldUrl['url'] ?? null) === ($newUrl['url'] ?? null)) {
            return true;
        }

        if ($moved && self::hasApproval($oldFormId, $oldIntegrationId)) {
            return false;
        }
        if (!self::hasApproval($formId, $integrationId)) {
            return true;
        }

        $defaults = IntegrationRecord::findOne(['id' => $integrationId]);
        $previous = self::effectiveUrl($defaults?->metadata, $moved ? null : ($old['metadata'] ?? null));

        return $previous === self::effectiveUrl($defaults?->metadata, $record->metadata);
    }

    private static function hasApproval(int $formId, int $integrationId): bool
    {
        return DB::table(FormRecord::TABLE_STD)
            ->where('id', $formId)
            ->where(FormRecord::ADVANCED_POST_FORWARDING, $integrationId)
            ->whereNotNull(FormRecord::POST_FORWARDING_APPROVAL_HASH)
            ->exists()
        ;
    }
}
