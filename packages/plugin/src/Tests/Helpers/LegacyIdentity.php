<?php

namespace Solspace\Freeform\Tests\Helpers;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Lets a plain stub returned by a fake `Craft::$app->user->getIdentity()` pass through the
 * `Guard::user(): ?Authenticatable` contract while still answering the stub's own members.
 *
 * @see LegacyAuthManager
 */
class LegacyIdentity implements Authenticatable
{
    public function __construct(private readonly object $identity, private readonly ?object $user = null) {}

    public function __get(string $name): mixed
    {
        return $this->identity->{$name} ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->identity->{$name});
    }

    public function __call(string $name, array $arguments): mixed
    {
        if (!method_exists($this->identity, $name) && !method_exists($this->identity, '__call')) {
            // Native `User` element checks answer through the fake Yii user component.
            $fallback = match ($name) {
                'isAdmin' => 'getIsAdmin',
                'can' => 'checkPermission',
                default => $name,
            };

            if (null !== $this->user && method_exists($this->user, $fallback)) {
                return $this->user->{$fallback}(...$arguments);
            }
        }

        return $this->identity->{$name}(...$arguments);
    }

    public function unwrap(): object
    {
        return $this->identity;
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->identity->id ?? null;
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return '';
    }
}
