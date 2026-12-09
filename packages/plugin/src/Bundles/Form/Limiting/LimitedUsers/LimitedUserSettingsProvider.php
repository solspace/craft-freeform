<?php

namespace Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers;

use Solspace\Freeform\Models\Eloquent\EloquentReadGate;
use Solspace\Freeform\Models\Eloquent\LimitedUsersRepository;
use Solspace\Freeform\Records\LimitedUsersRecord;
use Solspace\Freeform\Records\SoftLimitedUsersRecord;

class LimitedUserSettingsProvider
{
    private array $cache = [];

    /** Craft 6 Eloquent read path. Lazily created. */
    private ?EloquentReadGate $eloquent = null;

    public function getSettings(?int $id): ?array
    {
        if (!\array_key_exists($id, $this->cache)) {
            if (!$id) {
                $this->cache[$id] = null;

                return null;
            }

            $settingsJson = $this->settingsJsonForId($id);
            if (null === $settingsJson) {
                $this->cache[$id] = null;

                return null;
            }

            $this->cache[$id] = json_decode($settingsJson, true);
        }

        $settings = $this->cache[$id];
        $date = $settings['props.date'] ?? null;
        if (\is_array($date) && !\in_array('picker', $date, true)
            && \in_array('datepicker', $date, true) && \in_array('nativeTypes', $date, true)) {
            // The new picker selector replaces both legacy controls. Require both
            // permissions so upgrading never grants access to a restricted mode.
            $settings['props.date'][] = 'picker';
            $settings['props.date'][] = 'minuteStep';
        }

        return $settings;
    }

    /**
     * Test seam / manual override for the Eloquent reader. Pass null to re-evaluate availability.
     */
    public function setEloquentRepository(?LimitedUsersRepository $repository): void
    {
        $this->eloquent()->set($repository);
    }

    private function settingsJsonForId(int $id): ?string
    {
        if (LimitedUsersRecord::softAvailable()) {
            return SoftLimitedUsersRecord::findOne(['id' => $id])?->settings;
        }

        [$resolved, $row] = $this->eloquent()->attempt(
            static fn (LimitedUsersRepository $repository): ?array => $repository->findRowById($id),
            __METHOD__,
        );
        if ($resolved) {
            return null !== $row ? (string) ($row['settings'] ?? '') : null;
        }

        $record = LimitedUsersRecord::findOne(['id' => $id]);

        return $record?->settings;
    }

    /**
     * @return EloquentReadGate<LimitedUsersRepository>
     */
    private function eloquent(): EloquentReadGate
    {
        return $this->eloquent ??= new EloquentReadGate(
            LimitedUsersRepository::isAvailable(...),
            static fn (): LimitedUsersRepository => new LimitedUsersRepository(),
        );
    }
}
