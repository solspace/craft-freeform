<?php

namespace Solspace\Freeform\Services\Integrations;

use CraftCms\Cms\Support\Facades\I18N;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\AiModelNotices;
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
