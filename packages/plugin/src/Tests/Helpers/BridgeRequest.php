<?php

namespace Solspace\Freeform\Tests\Helpers;

use Illuminate\Http\Request;

/**
 * Laravel request whose accessors defer to the fake `Craft::$app->request` when a test provides one.
 *
 * @see LegacyCraftAppBridge
 */
class BridgeRequest extends Request
{
    public function path(): string
    {
        $legacyPath = $this->legacy(['getPathInfo'], [], null, null);
        if (\is_string($legacyPath) && '' !== $legacyPath) {
            return ltrim($legacyPath, '/');
        }

        return parent::path();
    }

    public function isCpRequest(): bool
    {
        return (bool) $this->legacy(['getIsCpRequest'], [], 'isCpRequest', false);
    }

    public function post($key = null, $default = null)
    {
        $legacy = LegacyCraftAppBridge::legacy('request');
        if (\is_object($legacy)) {
            if (null === $key) {
                return LegacyCraftAppBridge::call($legacy, ['post', 'getBodyParams'], [], parent::post());
            }

            $value = LegacyCraftAppBridge::call($legacy, ['post', 'getBodyParam'], [$key, $default], null);
            if (null !== $value) {
                return $value;
            }
        }

        return parent::post($key, $default);
    }

    public function query($key = null, $default = null)
    {
        $legacy = LegacyCraftAppBridge::legacy('request');
        if (\is_object($legacy) && null !== $key) {
            $value = LegacyCraftAppBridge::call($legacy, ['getQueryParam', 'get'], [$key, $default], null);
            if (null !== $value) {
                return $value;
            }
        }

        return parent::query($key, $default);
    }

    public function input($key = null, $default = null)
    {
        $legacy = LegacyCraftAppBridge::legacy('request');
        if (\is_object($legacy) && null !== $key) {
            $value = LegacyCraftAppBridge::call($legacy, ['getParam'], [$key, $default], null);
            if (null !== $value) {
                return $value;
            }
        }

        return parent::input($key, $default);
    }

    public function ip(): ?string
    {
        return $this->legacy(['getUserIP'], [], null, null) ?? parent::ip();
    }

    public function userAgent(): ?string
    {
        return $this->legacy(['getUserAgent'], [], null, null) ?? parent::userAgent();
    }

    public function ajax(): bool
    {
        return (bool) ($this->legacy(['getIsAjax'], [], 'isAjax', null) ?? parent::ajax());
    }

    public function acceptsJson(): bool
    {
        return (bool) ($this->legacy(['getAcceptsJson'], [], null, null) ?? parent::acceptsJson());
    }

    public function secure(): bool
    {
        return (bool) ($this->legacy(['getIsSecureConnection'], [], null, null) ?? parent::secure());
    }

    public function getContent(bool $asResource = false): string
    {
        return $this->legacy(['getRawBody'], [], null, null) ?? parent::getContent($asResource);
    }

    public function siteToken(): ?string
    {
        return $this->legacy(['getSiteToken'], [], null, null);
    }

    public function isSiteRequest(): bool
    {
        return (bool) ($this->legacy(['getIsSiteRequest'], [], 'isSiteRequest', null) ?? !$this->isCpRequest());
    }

    public function getToken(): ?string
    {
        return $this->legacy(['getToken'], [], null, null);
    }

    public function isPreview(): bool
    {
        return (bool) $this->legacy(['getIsPreview'], [], 'isPreview', false);
    }

    private function legacy(array $methods, array $arguments, ?string $property, mixed $default): mixed
    {
        $legacy = LegacyCraftAppBridge::legacy('request');
        if (!\is_object($legacy)) {
            return $default;
        }

        $result = LegacyCraftAppBridge::call($legacy, $methods, $arguments, null);
        if (null === $result && null !== $property && isset($legacy->{$property})) {
            $result = $legacy->{$property};
        }

        return $result ?? $default;
    }
}
