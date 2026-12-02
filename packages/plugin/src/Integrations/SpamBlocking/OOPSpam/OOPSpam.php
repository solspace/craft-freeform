<?php

namespace Solspace\Freeform\Integrations\SpamBlocking\OOPSpam;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\SpamBlocking\RemoteSpamFilter;

#[Edition(Edition::LITE)]
#[Edition(Edition::PRO)]
#[Type(name: 'OOPSpam', type: Type::TYPE_SPAM_BLOCK, readme: __DIR__.'/README.md', iconPath: __DIR__.'/icon.svg')]
class OOPSpam extends RemoteSpamFilter
{
    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\Integer(label: 'Spam Score Threshold', instructions: 'Flag submissions with this score or higher.', order: 20, min: 1, max: 6)]
    protected int $spamThreshold = 3;

    protected function check(Form $form, string $apiKey, array $signals): ?bool
    {
        $publicIp = filter_var($signals['ip'], \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE);
        $response = $this->post('https://api.oopspam.com/v1/spamdetection', [
            'headers' => ['X-Api-Key' => $apiKey],
            'json' => array_filter([
                'content' => $signals['content'],
                'senderIP' => $publicIp ?: null,
                'email' => $signals['email'],
                'checkForLength' => false,
            ], static fn (mixed $value) => null !== $value && '' !== $value),
        ]);

        $data = json_decode((string) $response->getBody(), true, flags: \JSON_THROW_ON_ERROR);
        $score = $data['Score'] ?? null;
        if (!\is_int($score) || $score < 0 || $score > 6) {
            return null;
        }

        return $score >= max(1, min(6, $this->spamThreshold));
    }
}
