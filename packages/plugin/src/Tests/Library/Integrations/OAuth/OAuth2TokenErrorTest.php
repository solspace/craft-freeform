<?php

namespace Solspace\Freeform\Tests\Library\Integrations\OAuth;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Integrations\EmailMarketing\Mailchimp\Versions\MailchimpV3;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2TokenError;

#[CoversClass(OAuth2TokenError::class)]
class OAuth2TokenErrorTest extends TestCase
{
    #[TestWith([401, null, 'Mailchimp rejected the app credentials.'])]
    #[TestWith([400, 'invalid_client', 'Mailchimp rejected the app credentials.'])]
    #[TestWith([400, 'invalid_grant', 'Mailchimp rejected the authorization code.'])]
    #[TestWith([400, null, 'Mailchimp rejected the authorization request.'])]
    #[TestWith([429, null, 'too many authorization requests'])]
    #[TestWith([503, null, 'returned a server error'])]
    #[TestWith([200, null, 'did not return a usable access token'])]
    public function testMailchimpFailuresProvideActionableGuidance(int $status, ?string $code, string $expected): void
    {
        $mailchimp = $this->createMock(MailchimpV3::class);
        $error = OAuth2TokenError::fromResponse($status, (object) [
            'error' => $code,
            'error_description' => 'private-provider-description',
        ]);

        self::assertSame($code, $error->getCode());
        self::assertStringContainsString($expected, $error->getMessage($mailchimp));
        self::assertStringNotContainsString('private-provider-description', $error->getMessage($mailchimp));
    }

    public function testUnrecognizedProviderErrorsCannotReachDiagnostics(): void
    {
        $error = OAuth2TokenError::fromResponse(400, (object) ['error' => 'private-provider-code']);

        self::assertNull($error->getCode());
    }

    public function testOnlySuccessfulTokenResponsesCanCompleteAuthorization(): void
    {
        $payload = (object) ['access_token' => 'a-token'];
        self::assertNull(OAuth2TokenError::fromResponse(200, $payload));
        self::assertNotNull(OAuth2TokenError::fromResponse(400, $payload));
        self::assertNotNull(OAuth2TokenError::fromResponse(200, (object) ['access_token' => []]));
        self::assertNotNull(OAuth2TokenError::fromResponse(200, (object) ['access_token' => '']));
    }
}
