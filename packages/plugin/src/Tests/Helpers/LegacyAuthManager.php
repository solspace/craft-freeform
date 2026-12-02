<?php

namespace Solspace\Freeform\Tests\Helpers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;

/**
 * Stand-in for Laravel's auth manager that reads the fake `Craft::$app->user`,
 * and also accepts {@see Guard::setUser()} / {@see Guard::logout()} for queue-job tests
 * that temporarily impersonate a user through `craftAuth()`.
 *
 * @see LegacyCraftAppBridge
 */
class LegacyAuthManager
{
    private ?object $defaultGuard = null;

    public function getDefaultDriver(): string
    {
        return 'craft';
    }

    public function shouldUse(?string $name): void {}

    public function guard(?string $name = null): object
    {
        return $this->defaultGuard ??= new class implements Guard {
            private ?Authenticatable $override = null;
            private bool $overrideSet = false;

            public function id(): int|string|null
            {
                $user = $this->user();
                if (null === $user) {
                    return null;
                }

                return $user->getAuthIdentifier();
            }

            public function user(): ?Authenticatable
            {
                if ($this->overrideSet) {
                    return $this->override;
                }

                $user = LegacyCraftAppBridge::legacy('user');

                $identity = \is_object($user) && method_exists($user, 'getIdentity') ? $user->getIdentity() : null;
                if (null === $identity && \is_object($user) && !method_exists($user, 'getIdentity')
                    && (method_exists($user, 'getIsAdmin') || method_exists($user, 'checkPermission'))) {
                    // Stub users that only answer permission questions still stand for a signed-in user.
                    $identity = $user;
                }
                if (\is_object($identity) && !$identity instanceof Authenticatable) {
                    return new LegacyIdentity($identity, $user);
                }

                return $identity;
            }

            public function guest(): bool
            {
                return null === $this->id();
            }

            public function check(): bool
            {
                return !$this->guest();
            }

            public function hasUser(): bool
            {
                return null !== $this->user();
            }

            public function validate(array $credentials = []): bool
            {
                return false;
            }

            public function setUser(Authenticatable $user): void
            {
                $this->override = $user;
                $this->overrideSet = true;

                // Keep Yii-style stubs in sync when tests still assert on Craft::$app->getUser().
                $component = LegacyCraftAppBridge::legacy('user');
                if (\is_object($component) && method_exists($component, 'setIdentity')) {
                    $component->setIdentity($user instanceof LegacyIdentity ? $user->unwrap() : $user);
                }
            }

            public function logout(): void
            {
                $this->override = null;
                $this->overrideSet = true;

                $component = LegacyCraftAppBridge::legacy('user');
                if (\is_object($component) && method_exists($component, 'setIdentity')) {
                    $component->setIdentity(null);
                }
            }
        };
    }
}
