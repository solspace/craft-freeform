<?php

namespace Solspace\Freeform\Tests\Integrations\EmailMarketing\Dotdigital;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\EmailMarketing\Dotdigital\Versions\DotdigitalV3;
use Solspace\Freeform\Library\Integrations\Types\EmailMarketing\DataObjects\ListObject;

#[CoversClass(DotdigitalV3::class)]
class DotdigitalV3Test extends TestCase
{
    #[DataProvider('emailSettings')]
    public function testSendsOptionalEmailSettingsOnContactImport(array $settings, array $expected, bool $withoutChallenge): void
    {
        $type = (new IntegrationTypeProvider())->getTypeDefinition(DotdigitalV3::class);
        $integration = new DotdigitalV3(1, null, null, null, true, false, 'dotdigital', 'Dotdigital', $type, new NullLogger());
        $integration->setApiUrl('https://r1-api.dotdigital.com');

        $email = $this->createMock(FieldInterface::class);
        $email->method('getUid')->willReturn('email-field');
        $email->method('getValue')->willReturn('Test+Forms@example.test');
        $form = $this->createMock(Form::class);
        $form->expects(self::once())->method('get')->with('email-field')->willReturn($email);

        $properties = (new \ReflectionClass(PropertyProvider::class))->newInstanceWithoutConstructor();
        foreach ($settings + ['mailingList' => new ListObject('42', 'Subscribers'), 'emailField' => $email] as $handle => $value) {
            $properties->setObjectValue($integration, $handle, $value);
        }

        $handler = new MockHandler([new Response(200, [], '{"contactId":123}')]);
        $integration->push($form, new Client(['handler' => $handler]));

        $request = $handler->getLastRequest();
        self::assertSame('PATCH', $request->getMethod());
        self::assertSame(
            '/contacts/v3/email/test%2Bforms%40example.test?merge-option=overwrite-if-not-empty',
            $request->getRequestTarget(),
        );
        $body = json_decode((string) $request->getBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([
            'identifiers' => ['email' => 'test+forms@example.test'],
            'dataFields' => [],
            'lists' => [42],
            'channelProperties' => [
                'email' => ['resubscribeOptions' => ['resubscribeWithNoChallenge' => $withoutChallenge]] + $expected,
            ],
        ], $body);
    }

    public static function emailSettings(): iterable
    {
        yield 'historical settings stay inactive' => [
            ['optInType' => 'VerifiedDouble', 'emailType' => 'Html'],
            [],
            true,
        ];

        yield 'verified double and HTML' => [
            ['emailChannelOptInType' => 'verifiedDouble', 'emailChannelType' => 'html'],
            ['optInType' => 'verifiedDouble', 'emailType' => 'html'],
            false,
        ];

        yield 'plain text with cleared opt-in type' => [
            ['emailChannelOptInType' => '', 'emailChannelType' => 'plainText'],
            ['emailType' => 'plainText'],
            true,
        ];

        yield 'double with cleared email type' => [
            ['emailChannelOptInType' => 'double', 'emailChannelType' => ''],
            ['optInType' => 'double'],
            true,
        ];
    }
}
