<?php

namespace Solspace\Freeform\Integrations\SpamBlocking\CleanTalk;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\SpamBlocking\RemoteSpamFilter;

#[Edition(Edition::LITE)]
#[Edition(Edition::PRO)]
#[Type(name: 'CleanTalk', type: Type::TYPE_SPAM_BLOCK, readme: __DIR__.'/README.md', iconPath: __DIR__.'/icon.svg')]
class CleanTalk extends RemoteSpamFilter
{
    protected function check(Form $form, string $apiKey, array $signals): ?bool
    {
        $response = $this->post('https://moderate.cleantalk.org/api2.0', [
            'json' => [
                'method_name' => '' === $signals['content'] ? 'check_newuser' : 'check_message',
                'auth_key' => $apiKey,
                'sender_ip' => $signals['ip'],
                'sender_email' => $signals['email'],
                'message' => $signals['content'],
                'sender_info' => json_encode([
                    'USER_AGENT' => $signals['userAgent'],
                    'REFFERRER' => $signals['referrer'],
                ], \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE),
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true, flags: \JSON_THROW_ON_ERROR);
        if (!empty($data['inactive']) || !empty($data['error_no']) || \in_array($data['account_status'] ?? null, [0, '0'], true)) {
            return null;
        }

        return match ($data['allow'] ?? null) {
            0, '0' => true,
            1, '1' => false,
            default => null,
        };
    }
}
