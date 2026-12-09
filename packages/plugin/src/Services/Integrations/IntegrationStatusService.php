<?php

namespace Solspace\Freeform\Services\Integrations;

use CraftCms\Cms\Support\Facades\I18N;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\AiModelNotices;
use Solspace\Freeform\Integrations\CRM\HubSpot\Versions\HubSpotV3;
use Solspace\Freeform\Library\Helpers\PermissionHelper;

class IntegrationStatusService
{
    public function getNotices(bool $recordActivity = true): array
    {
        $notices = (new AiModelNotices())->savedNotices($recordActivity);
        $formatter = new \IntlDateFormatter(
            I18N::getLocale()->id,
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::NONE,
            'UTC',
        );
        foreach ($notices as &$notice) {
            $params = $notice;
            if (!empty($notice['date'])) {
                $params['date'] = $formatter->format(new \DateTimeImmutable($notice['date'], new \DateTimeZone('UTC')));
            }

            $notice['message'] = match ($notice['status']) {
                'retired' => Freeform::t('{model} was retired on {date}. Choose and test a supported model.', $params),
                'retiring' => Freeform::t('{model} is scheduled to retire on {date}. Choose and test a replacement before then.', $params),
                default => Freeform::t('The provider recently rejected {model}. Check the model ID and account access.', $params),
            };

            $notice['summary'] = match ($notice['status']) {
                'retired' => Freeform::t('{model} retired on {date}.', $params),
                'retiring' => Freeform::t('{model} retires on {date}.', $params),
                default => Freeform::t('{model} is unavailable.', $params),
            };
        }
        unset($notice);

        foreach (Freeform::getInstance()->integrations->getAllIntegrations(Type::TYPE_CRM) as $record) {
            $integration = $record->getIntegrationObject();
            if (!$integration instanceof HubSpotV3 || !$integration->isEnabled()) {
                continue;
            }

            $date = '2027-03-30';
            $formattedDate = $formatter->format(new \DateTimeImmutable($date, new \DateTimeZone('UTC')));
            $notices[] = [
                'id' => $integration->getId(),
                'name' => $integration->getName(),
                'provider' => 'HubSpot',
                'status' => 'upgrade',
                'date' => $date,
                'summary' => Freeform::t('v4 support ends on {date}.', ['date' => $formattedDate]),
                'path' => 'integrations/crm/HubSpotV3/'.$integration->getId(),
                'replacementPath' => 'integrations/crm/HubSpotServiceKey',
                'source' => 'https://developers.hubspot.com/changelog/deprecating-support-for-hubspot-v4-apis',
                'message' => Freeform::t('This connection uses HubSpot’s v4 API to link contacts, companies, and deals. HubSpot ends v4 support on {date}. Set up a separate HubSpot (Service Key) connection, which uses the date-based API, and test your form mappings before switching.', ['date' => $formattedDate]),
            ];
        }

        $priority = ['retired' => 0, 'unavailable' => 0, 'retiring' => 1, 'upgrade' => 1];
        usort($notices, static fn (array $a, array $b) => [$priority[$a['status']], $a['date'] ?? '', $a['id']] <=> [$priority[$b['status']], $b['date'] ?? '', $b['id']]);

        return $notices;
    }

    public function getBadgeCount(bool $canManage): int
    {
        $noticeIds = array_column($this->getNotices(recordActivity: false), 'id');
        $errorIds = $canManage ? array_keys($this->getConnectionStatus()['errors']) : [];

        return \count(array_unique([...$noticeIds, ...$errorIds]));
    }

    public function getWidgetStatus(): array
    {
        $attention = $upcoming = [];
        foreach ($this->getNotices() as $notice) {
            if (\in_array($notice['status'], ['retired', 'unavailable'], true)) {
                $attention[$notice['id']] = $notice + ['level' => 'error'];
            } else {
                $upcoming[$notice['id']] = $notice + ['level' => 'warning'];
            }
        }

        $connections = $this->getConnectionStatus();
        foreach ($connections['errors'] as $id => $error) {
            if (isset($attention[$id])) {
                $attention[$id]['connectionErrorSummary'] = $error['summary'];
                $attention[$id]['connectionErrorSince'] = $error['connectionErrorSince'];
            } else {
                $attention[$id] = $error;
            }
        }

        return [
            'attention' => \count($attention),
            'upcoming' => \count($upcoming),
            'awaiting' => $connections['awaiting'],
            'confirmed' => $connections['confirmed'],
            'entries' => array_merge(array_values($attention), array_values($upcoming)),
        ];
    }

    protected function getConnectionStatus(): array
    {
        $freeform = Freeform::getInstance();
        $types = array_column(app(IntegrationTypeProvider::class)->getAllTypeDefinitions(), null, 'class');
        $integrations = $freeform->integrations->getAllIntegrations();
        $checks = ConnectionCheckStatus::fromCraft()->getStatuses($integrations);
        $canManage = PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);
        $errors = [];
        $awaiting = $confirmed = 0;
        foreach ($integrations as $integration) {
            $type = $types[$integration->class] ?? null;
            $check = $checks[$integration->id] ?? null;
            if (!$check || !$type || !$type->editionCheck($freeform->edition()) || !$type->class::isInstallable()) {
                continue;
            }

            if ('awaiting' === $check['status']) {
                ++$awaiting;

                continue;
            }
            if ('authorized' === $check['status']) {
                ++$confirmed;

                continue;
            }

            $errors[$integration->id] = [
                'level' => 'error',
                'name' => $integration->name ?: $type->name,
                'summary' => $canManage && null !== $check['summary']
                    ? Freeform::t('Connection error. {error}', ['error' => Freeform::t($check['summary'])])
                    : Freeform::t('Connection error'),
                'connectionErrorSince' => $check['failedSince'],
                'path' => 'integrations/'.$type->type.'/'.$type->shortName.'/'.$integration->id,
            ];
        }

        return ['errors' => $errors, 'awaiting' => $awaiting, 'confirmed' => $confirmed];
    }
}
