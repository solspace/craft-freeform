<?php

namespace Solspace\Freeform\Console\Commands\Concerns;

use Solspace\Freeform\Freeform;

trait HandlesPurgeScope
{
    private function purgeAge(string $option, string $alias, ?int $maximum = null): ?int
    {
        $age = $this->option($option) ?? $this->option($alias);
        if ($this->option('all')) {
            if (null !== $age) {
                throw new \InvalidArgumentException("Use either --{$option} or --all.");
            }
            if (!$this->input->isInteractive()) {
                throw new \InvalidArgumentException('--all requires interactive confirmation.');
            }

            return null;
        }

        if (null !== $maximum) {
            $days = filter_var($age, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $maximum]]);
            if (false === $days) {
                throw new \InvalidArgumentException("--{$option} must be a whole number from 1 to {$maximum}.");
            }

            return $days;
        }

        if (!is_numeric($age) || (int) $age <= 0) {
            throw new \InvalidArgumentException("Specify a positive age with --{$option}, or use --all.");
        }

        return (int) $age;
    }

    /** @return array{?int, string} */
    private function purgeFormScope(): array
    {
        $identifier = $this->option('form') ?? $this->option('f');
        if (null === $identifier) {
            return [null, 'across all forms'];
        }

        $forms = Freeform::getInstance()->forms;
        $form = ctype_digit($identifier) ? $forms->getFormById((int) $identifier) : $forms->getFormByHandle($identifier);
        if (!$form?->getId()) {
            throw new \InvalidArgumentException('No form found. Specify a valid form handle or ID with --form.');
        }

        return [$form->getId(), \sprintf('for form "%s" (ID %d)', $form->getHandle(), $form->getId())];
    }

    private function confirmPurge(string $scope): bool
    {
        $this->warn("This will permanently delete {$scope}.");

        return $this->confirm('Continue?');
    }
}
