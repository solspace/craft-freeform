<?php

namespace Solspace\Freeform\Services\Headless\Profile;

use Solspace\Freeform\Services\FormsService;
use yii\base\InvalidConfigException;
use yii\helpers\StringHelper;

final class ProfileContextToken
{
    private const PURPOSE = 'freeform:headless-profile-context:v1';
    private const LIFETIME = 1800;

    public function __construct(
        private HeadlessProfileRegistry $registry,
        private ProfilePropertyExtractor $propertyExtractor,
        private FormsService $forms,
    ) {}

    /** Issue a token from trusted server code after authorizing the caller's context. */
    public function issue(string $profileName, array $properties = []): string
    {
        $profile = $this->registry->get($profileName);
        if (!$profile || '' === $profile->formHandle) {
            throw new \InvalidArgumentException('A configured headless profile with a form is required.');
        }

        $key = $this->getSigningKey();
        if (null === $key) {
            throw new InvalidConfigException('A Craft security key is required to issue headless context tokens.');
        }

        $properties = $this->propertyExtractor->normalize($properties, $profile->properties);
        $context = $this->getContext($profile, $properties);
        if (null === $context) {
            throw new \InvalidArgumentException('The headless profile’s form is not available on this site.');
        }

        $data = json_encode([
            'expires' => time() + self::LIFETIME,
            'context' => $context,
        ], \JSON_THROW_ON_ERROR);

        return rtrim(StringHelper::base64UrlEncode(\Craft::$app->getSecurity()->hashData($data, $key)), '=');
    }

    public function matches(string $token, HeadlessProfile $profile, array $properties): bool
    {
        if (\strlen($token) > 512 || 1 !== preg_match('/\A[A-Za-z0-9_-]+\z/', $token)) {
            return false;
        }

        $data = base64_decode(strtr($token, '-_', '+/'), true);
        $key = $this->getSigningKey();
        if (false === $data || null === $key) {
            return false;
        }

        $verified = \Craft::$app->getSecurity()->validateData($data, $key);
        if (false === $verified) {
            return false;
        }

        $claims = json_decode($verified, true, 4);

        if (!\is_int($claims['expires'] ?? null) || $claims['expires'] <= time() || !\is_string($claims['context'] ?? null)) {
            return false;
        }

        try {
            return $claims['context'] === $this->getContext($profile, $properties);
        } catch (\JsonException) {
            return false;
        }
    }

    private function getContext(HeadlessProfile $profile, array $properties): ?string
    {
        $form = $this->forms->getFormByHandle($profile->formHandle);
        if (!$form) {
            return null;
        }

        ksort($properties, \SORT_STRING);

        return hash('sha256', json_encode([
            $profile->name,
            $form->getUid(),
            \Craft::$app->getSites()->getCurrentSite()->id,
            $properties,
        ], \JSON_THROW_ON_ERROR));
    }

    private function getSigningKey(): ?string
    {
        $key = \Craft::$app->getConfig()->getGeneral()->securityKey;

        return \is_string($key) && '' !== $key
            ? \Craft::$app->getSecurity()->hkdf('sha256', $key, info: self::PURPOSE)
            : null;
    }
}
