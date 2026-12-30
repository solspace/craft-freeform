<?php

namespace Solspace\Freeform\Services\Headless\Profile;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Solspace\Freeform\Services\FormsService;

final class ProfileContextToken
{
    private const PURPOSE = 'freeform:headless-profile-context:v1';
    private const LIFETIME = 1800;

    public function __construct(
        private HeadlessProfileRegistry $registry,
        private ProfilePropertyExtractor $properties,
        private FormsService $forms,
    ) {}

    /** Issue only from trusted server code after authorizing the profile and properties for the caller. */
    public function issue(string $profileName, array $properties = []): string
    {
        $profile = $this->registry->get($profileName);
        if (!$profile || '' === $profile->formHandle) {
            throw new \InvalidArgumentException('A configured headless profile with a form is required.');
        }

        $properties = $this->properties->normalize($properties, $profile->properties);
        $context = $this->context($profile, $properties);
        if (null === $context) {
            throw new \InvalidArgumentException('The headless profile form is not available on this site.');
        }

        return Crypt::encryptString(json_encode([
            'purpose' => self::PURPOSE,
            'expires' => time() + self::LIFETIME,
            'context' => $context,
        ], \JSON_THROW_ON_ERROR));
    }

    public function matches(string $token, HeadlessProfile $profile, array $properties): bool
    {
        if ('' === $token || \strlen($token) > 2048) {
            return false;
        }

        try {
            $claims = json_decode(Crypt::decryptString($token), true, 4, \JSON_THROW_ON_ERROR);
            if (
                self::PURPOSE !== ($claims['purpose'] ?? null)
                || !\is_int($claims['expires'] ?? null)
                || $claims['expires'] <= time()
                || !\is_string($claims['context'] ?? null)
            ) {
                return false;
            }

            return $claims['context'] === $this->context($profile, $properties);
        } catch (DecryptException|\JsonException) {
            return false;
        }
    }

    private function context(HeadlessProfile $profile, array $properties): ?string
    {
        $form = $this->forms->getFormByHandle($profile->formHandle);
        if (!$form) {
            return null;
        }

        ksort($properties, \SORT_STRING);

        return hash('sha256', json_encode([
            $profile->name,
            $form->getUid(),
            Sites::getCurrentSite()->id,
            $properties,
        ], \JSON_THROW_ON_ERROR));
    }
}
