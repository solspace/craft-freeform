<?php

namespace Solspace\Freeform\Tests\Integrations\CRM\Tripleseat;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Fields\Implementations\DropdownField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\CRM\Tripleseat\Tripleseat;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;

#[CoversClass(Tripleseat::class)]
class TripleseatTest extends TestCase
{
    #[DataProvider('guestCounts')]
    public function testCreatesLeadWithGuestCountAndOriginalSelection(string $selection, int $count): void
    {
        $integration = $this->createIntegration();
        $mapping = $this->createMapping()
            ->add('guest_count', FieldMapItem::TYPE_RELATION, 'guests')
            ->add('additional_information', FieldMapItem::TYPE_PRESET, 'Outdoor ceremony')
        ;

        (new \ReflectionProperty(Tripleseat::class, 'leadMapping'))->setValue($integration, $mapping);
        $form = $this->createMock(Form::class);
        $field = $this->createMock(DropdownField::class);
        $field->method('getValue')->willReturn('selected-option');
        $field->method('getOptions')->willReturn((new OptionCollection())->add('selected-option', $selection));
        $form->method('get')->with('guests')->willReturn($field);

        $handler = new MockHandler([new Response(200, [], '{"success_message":"Lead created"}')]);
        $integration->push($form, new Client(['handler' => $handler]));

        $request = $handler->getLastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.tripleseat.com/v1/leads/create.json?public_key=test-key', (string) $request->getUri());
        self::assertSame([
            'lead' => [
                'first_name' => 'Sam',
                'last_name' => 'Taylor',
                'email_address' => 'sam@example.test',
                'phone_number' => '+1 555 555 0123',
                'event_date' => '2027-03-09',
                'guest_count' => $count,
                'additional_information' => "Outdoor ceremony\n\nGuest count selection: ".$selection,
                'location_id' => 29205,
                'lead_source_id' => 42,
            ],
        ], json_decode((string) $request->getBody(), true));
    }

    public static function guestCounts(): iterable
    {
        yield ['100 to 150', 150];

        yield ['100-150', 150];

        yield ['100–150', 150];

        yield ['200+', 200];

        yield ['1,000–1,500 guests', 1500];

        yield ['75', 75];
    }

    public function testRejectsAnUnrecognizedGuestCountBeforeSending(): void
    {
        $integration = $this->createIntegration();
        $mapping = $this->createMapping()->add('guest_count', FieldMapItem::TYPE_PRESET, 'To be determined');
        (new \ReflectionProperty(Tripleseat::class, 'leadMapping'))->setValue($integration, $mapping);
        $handler = new MockHandler();
        $this->expectExceptionMessage('Tripleseat could not determine a guest count.');

        try {
            $integration->push($this->createMock(Form::class), new Client(['handler' => $handler]));
        } finally {
            self::assertNull($handler->getLastRequest());
        }
    }

    public function testConnectionCheckReadsLocationsWithoutCreatingALead(): void
    {
        $handler = new MockHandler([new Response(200, [], '[]')]);

        self::assertTrue($this->createIntegration()->checkConnection(new Client(['handler' => $handler])));
        self::assertSame('GET', $handler->getLastRequest()->getMethod());
        self::assertSame('/v1/locations.json', $handler->getLastRequest()->getUri()->getPath());
    }

    #[DataProvider('consentValues')]
    public function testOnlyAffirmativeConsentIsSent(string $value, ?int $expected): void
    {
        $integration = $this->createIntegration();
        $mapping = $this->createMapping()->add('gdpr_consent_granted', FieldMapItem::TYPE_RELATION, 'consent');
        (new \ReflectionProperty(Tripleseat::class, 'leadMapping'))->setValue($integration, $mapping);
        $field = $this->createMock(CheckboxField::class);
        $field->method('getValue')->willReturn($value);
        $form = $this->createMock(Form::class);
        $form->method('get')->with('consent')->willReturn($field);
        $handler = new MockHandler([new Response(200, [], '{"success_message":"Lead created"}')]);

        $integration->push($form, new Client(['handler' => $handler]));

        $lead = json_decode((string) $handler->getLastRequest()->getBody(), true)['lead'];
        if (null === $expected) {
            self::assertArrayNotHasKey('gdpr_consent_granted', $lead);
        } else {
            self::assertSame($expected, $lead['gdpr_consent_granted']);
        }
    }

    public static function consentValues(): iterable
    {
        yield ['yes', 1];

        yield ['1', 1];

        yield ['', null];

        yield ['0', null];

        yield ['false', null];

        yield ['declined', null];
    }

    #[DataProvider('failedResponses')]
    public function testReportsFailuresWithoutExposingRequestOrResponseData(mixed $failure, string $expectedError): void
    {
        $integration = $this->createIntegration();
        (new \ReflectionProperty(Tripleseat::class, 'leadMapping'))->setValue($integration, $this->createMapping());
        $handler = new MockHandler([$failure]);

        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessageMatches('/^'.preg_quote($expectedError, '/').'$/');
        $integration->push($this->createMock(Form::class), new Client(['handler' => $handler]));
    }

    public static function failedResponses(): iterable
    {
        yield [new Response(422, [], '{"errors":["sam@example.test"]}'), 'Tripleseat returned HTTP 422.'];

        yield [new Response(200, [], '{"errors":["sam@example.test"]}'), 'Tripleseat rejected the request or returned an invalid response.'];

        yield [new Response(200, [], 'not json'), 'Tripleseat rejected the request or returned an invalid response.'];

        yield [new ConnectException('Network error includes test-key', new Request('POST', '/')), 'Could not reach Tripleseat.'];
    }

    private function createIntegration(): Tripleseat
    {
        $integration = $this->getMockBuilder(Tripleseat::class)
            ->setConstructorArgs([1, 1, null, null, true, false, 'tripleseat', 'Tripleseat', new Type('Tripleseat', Type::TYPE_CRM), new NullLogger()])
            ->onlyMethods(['getProcessedValue', 'getProcessableFields'])
            ->getMock()
        ;

        $integration->method('getProcessedValue')->willReturnArgument(0);
        $integration->method('getProcessableFields')->willReturnCallback(
            static function (string $category) use ($integration) {
                $fields = $integration->fetchFields($category, new Client());

                return array_combine(array_map(static fn ($field) => $field->getHandle(), $fields), $fields);
            },
        );

        foreach (['publicKey' => 'test-key', 'locationId' => 29205, 'leadSourceId' => 42] as $property => $value) {
            (new \ReflectionProperty(Tripleseat::class, $property))->setValue($integration, $value);
        }

        return $integration;
    }

    private function createMapping(): FieldMapping
    {
        return (new FieldMapping())
            ->add('first_name', FieldMapItem::TYPE_PRESET, 'Sam')
            ->add('last_name', FieldMapItem::TYPE_PRESET, 'Taylor')
            ->add('email_address', FieldMapItem::TYPE_PRESET, 'sam@example.test')
            ->add('phone_number', FieldMapItem::TYPE_PRESET, '+1 555 555 0123')
            ->add('event_date', FieldMapItem::TYPE_PRESET, '2027-03-09')
        ;
    }
}
