<?php

namespace Solspace\Freeform\Services\Integrations;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\AiModelNotices;
use Solspace\Freeform\Integrations\CRM\HubSpot\Versions\HubSpotV3;

class IntegrationStatusService
{
    public function getNotices(): array
    {
        $notices = (new AiModelNotices())->savedNotices();
        $formatter = \Craft::$app->getFormatter();
        foreach ($notices as &$notice) {
            $notice['message'] = match ($notice['status']) {
                'retired' => Freeform::t('{model} was retired on {date}. Choose and test a supported model.', $notice),
                'retiring' => Freeform::t('{model} is scheduled to retire on {date}. Choose and test a replacement before then.', $notice),
                default => Freeform::t('The provider recently rejected {model}. Check the model ID and account access.', $notice),
            };

            $summary = $notice;
            if (!empty($notice['date'])) {
                $summary['date'] = $formatter->asDate($notice['date'], 'medium');
            }
            $notice['summary'] = match ($notice['status']) {
                'retired' => Freeform::t('{model} retired on {date}.', $summary),
                'retiring' => Freeform::t('{model} retires on {date}.', $summary),
                default => Freeform::t('{model} is unavailable.', $summary),
            };
        }
        unset($notice);

        foreach (Freeform::getInstance()->integrations->getAllIntegrations(Type::TYPE_CRM) as $record) {
            $integration = $record->getIntegrationObject();
            if (!$integration instanceof HubSpotV3 || !$integration->isEnabled()) {
                continue;
            }

            $date = '2027-03-30';
            $notices[] = [
                'id' => $integration->getId(),
                'name' => $integration->getName(),
                'provider' => 'HubSpot',
                'status' => 'upgrade',
                'date' => $date,
                'summary' => Freeform::t('v4 support ends on {date}.', ['date' => $formatter->asDate($date, 'medium')]),
                'path' => 'integrations/crm/HubSpotV3/'.$integration->getId(),
                'replacementPath' => 'integrations/crm/HubSpotServiceKey',
                'source' => 'https://developers.hubspot.com/changelog/deprecating-support-for-hubspot-v4-apis',
                'message' => Freeform::t('This connection uses HubSpot’s v4 API to link contacts, companies, and deals. HubSpot ends v4 support on March 30, 2027. Set up a separate HubSpot (Service Key) connection, which uses the date-based API, and test your form mappings before switching.'),
            ];
        }

        $priority = ['retired' => 0, 'unavailable' => 0, 'retiring' => 1, 'upgrade' => 1];
        usort($notices, static fn (array $a, array $b) => [$priority[$a['status']], $a['date'] ?? '', $a['id']] <=> [$priority[$b['status']], $b['date'] ?? '', $b['id']]);

        return $notices;
    }
}
