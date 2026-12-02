<?php

namespace Solspace\Freeform\Integrations\SpamBlocking\Akismet;

use craft\helpers\UrlHelper;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\SpamBlocking\RemoteSpamFilter;

#[Edition(Edition::LITE)]
#[Edition(Edition::PRO)]
#[Type(name: 'Akismet', type: Type::TYPE_SPAM_BLOCK, readme: __DIR__.'/README.md', iconPath: __DIR__.'/icon.svg')]
class Akismet extends RemoteSpamFilter
{
    protected function check(Form $form, string $apiKey, array $signals): ?bool
    {
        $response = $this->post('https://rest.akismet.com/1.1/comment-check', [
            'headers' => ['User-Agent' => 'Freeform/5'],
            'form_params' => [
                'api_key' => $apiKey,
                'blog' => UrlHelper::siteUrl(siteId: $form->getSiteId()),
                'user_ip' => $signals['ip'],
                'user_agent' => $signals['userAgent'],
                'referrer' => $signals['referrer'],
                'comment_type' => 'contact-form',
                'comment_author_email' => $signals['email'],
                'comment_content' => $signals['content'],
            ],
        ]);

        return match (trim((string) $response->getBody())) {
            'true' => true,
            'false' => false,
            default => null,
        };
    }
}
