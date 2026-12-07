<?php

namespace Solspace\Freeform\migrations;

use craft\db\Query;
use craft\helpers\Json;
use Solspace\Freeform\Library\Migrations\StreamlinedInstallMigration;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Services\Integrations\ConnectionCheckStatus;

class m261206_220000_AddIntegrationChecks extends StreamlinedInstallMigration
{
    protected function defineTableData(): array
    {
        return [ConnectionCheckStatus::definition($this)];
    }

    protected function afterInstall(): bool
    {
        $checks = ConnectionCheckStatus::fromCraft();
        $cache = \Craft::$app->getCache();
        $integrations = (new Query())->select(['id', 'uid', 'enabled', 'connectionEstablished', 'class', 'metadata'])
            ->from(IntegrationRecord::TABLE)->where(['enabled' => true, 'connectionEstablished' => true])->each(db: $this->db)
        ;
        foreach ($integrations as $values) {
            $values['metadata'] = (array) Json::decodeIfJson($values['metadata']);
            $integration = new IntegrationModel($values);
            $error = $cache->get(['freeform', 'integration-connection-error', $integration->uid, $checks->fingerprint($integration)]);
            if (\is_string($error) || true === $error) {
                $checks->record($integration, 'error', \is_string($error) ? $error : null, 0);
            }
        }

        return true;
    }
}
