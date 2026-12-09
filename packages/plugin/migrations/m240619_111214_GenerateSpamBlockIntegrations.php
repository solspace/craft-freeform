<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\ProjectConfig;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\IntegrationRecord;

class m240619_111214_GenerateSpamBlockIntegrations extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if (!Cms::config()->allowAdminChanges) {
            return true;
        }

        if (!Plugins::getPlugin('freeform')) {
            return true;
        }

        // Read the original values: the v6 settings model no longer exposes them.
        $settings = (object) array_merge([
            'blockedEmails' => null, 'blockedKeywords' => null, 'blockedIpAddresses' => null,
            'showErrorsForBlockedEmails' => false, 'showErrorsForBlockedKeywords' => false,
            'blockedEmailsError' => 'Email blocked', 'blockedKeywordsError' => 'Keyword blocked',
        ], ProjectConfig::get('plugins.freeform.settings') ?? []);

        if ($settings->blockedEmails) {
            $record = new IntegrationRecord();
            $record->class = 'Solspace\Freeform\Integrations\SpamBlocking\Emails\BlockEmailAddresses';
            $record->type = 'spam-blocking';
            $record->name = 'Block Email Addresses';
            $record->handle = 'block-email-addresses';
            $record->enabled = true;
            $record->metadata = json_encode([
                'enabledByDefault' => true,
                'errorsBelowFields' => $settings->showErrorsForBlockedEmails,
                'errorMessage' => $settings->blockedEmailsError,
                'defaultEmails' => $settings->blockedEmails,
            ]);
            $record->save();
        }

        if ($settings->blockedKeywords) {
            $record = new IntegrationRecord();
            $record->class = 'Solspace\Freeform\Integrations\SpamBlocking\Keywords\BlockKeywords';
            $record->type = 'spam-blocking';
            $record->name = 'Block Keywords';
            $record->handle = 'block-keywords';
            $record->enabled = true;
            $record->metadata = json_encode([
                'enabledByDefault' => true,
                'errorsBelowFields' => $settings->showErrorsForBlockedKeywords,
                'errorMessage' => $settings->blockedKeywordsError,
                'defaultKeywords' => $settings->blockedKeywords,
            ]);
            $record->save();
        }

        if ($settings->blockedIpAddresses) {
            $record = new IntegrationRecord();
            $record->class = 'Solspace\Freeform\Integrations\SpamBlocking\IpAddresses\BlockIpAddresses';
            $record->type = 'spam-blocking';
            $record->name = 'Block IP Addresses';
            $record->handle = 'block-ip-addresses';
            $record->enabled = true;
            $record->metadata = json_encode([
                'enabledByDefault' => true,
                'defaultIps' => $settings->blockedIpAddresses,
            ]);
            $record->save();
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m240619_111214_GenerateSpamBlockIntegrations cannot be reverted.\n";

        return false;
    }
}
