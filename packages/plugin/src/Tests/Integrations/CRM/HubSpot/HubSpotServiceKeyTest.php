<?php

namespace Solspace\Freeform\Tests\Integrations\CRM\HubSpot;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Events\Integrations\RegisterIntegrationTypesEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\CRM\HubSpot\EventListeners\HubSpotClientConfiguration;
use Solspace\Freeform\Integrations\CRM\HubSpot\Versions\HubSpotServiceKey;
use Solspace\Freeform\Integrations\CRM\HubSpot\Versions\HubSpotV3;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Models\IntegrationModel;
use yii\di\Container;

#[CoversClass(HubSpotServiceKey::class)]
class HubSpotServiceKeyTest extends TestCase
{
    private array $history = [];

    public function testContactsOnlyAuthorizesDiscoversCreatesAndUpdatesWithTheSameKey(): void
    {
        $client = $this->client(
            new Response(200, [], '{"results":[]}'),
            new Response(200, [], '{"results":[
                {"name":"email","label":"Email","type":"string"},
                {"name":"segment","label":"Segment","type":"enumeration","options":[{"value":"client","label":"Client"}]},
                {"name":"hs_object_id","label":"Record ID","type":"number","modificationMetadata":{"readOnlyValue":true}}
            ]}'),
            new Response(404),
            new Response(201, [], '{"id":"123"}'),
            new Response(200, [], '{"id":"123"}'),
            new Response(200, [], '{"id":"123"}'),
        );
        $properties = ['email' => 'qa+forms@example.test', 'segment' => 'client'];
        $integration = $this->integration(['Contact' => $properties]);
        self::assertTrue($integration->checkConnection($client));
        $fields = $integration->fetchFields('Contact', $client);
        self::assertSame(['email', 'segment'], array_map(static fn (FieldObject $field) => $field->getHandle(), $fields));
        self::assertSame('client', $fields[1]->getOptions()->getIterator()->getArrayCopy()[0]->key);

        $cookie = $_COOKIE['hubspotutk'] ?? null;
        $_COOKIE['hubspotutk'] = 'obsolete-cookie';

        try {
            $integration->push($this->createMock(Form::class), $client);
            $integration->push($this->createMock(Form::class), $client);
        } finally {
            if (null === $cookie) {
                unset($_COOKIE['hubspotutk']);
            } else {
                $_COOKIE['hubspotutk'] = $cookie;
            }
        }

        self::assertSame([
            'GET /crm/objects/2026-09/contacts?limit=1',
            'GET /crm/properties/2026-09/contacts',
            'GET /crm/objects/2026-09/contacts/qa%2Bforms%40example.test?idProperty=email',
            'POST /crm/objects/2026-09/contacts',
            'GET /crm/objects/2026-09/contacts/qa%2Bforms%40example.test?idProperty=email',
            'PATCH /crm/objects/2026-09/contacts/123',
        ], $this->requestTargets());
        foreach ($this->history as ['request' => $request]) {
            self::assertSame('Bearer test-service-key', $request->getHeaderLine('Authorization'));
        }
        self::assertSame(['properties' => $properties], $this->jsonBody(3));
        self::assertSame(['properties' => $properties], $this->jsonBody(5));
    }

    public function testAllRecordsAreCreatedOrUpdatedAndAssociatedWithDefaultPutRequests(): void
    {
        $client = $this->client(
            new Response(200, [], '{"id":"101"}'),
            new Response(200, [], '{"id":"101"}'),
            new Response(200, [], '{"results":[{"id":"202"}]}'),
            new Response(200, [], '{"id":"202"}'),
            new Response(201, [], '{"id":"303"}'),
            new Response(200, [], '{"status":"COMPLETE","results":[{}]}'),
            new Response(200, [], '{"status":"COMPLETE","results":[{}]}'),
            new Response(200, [], '{"status":"COMPLETE","results":[{}]}'),
        );
        $company = ['domain' => 'example.test', 'name' => 'Example Test'];
        $deal = ['dealname' => 'QA deal', 'dealstage' => 'appointmentscheduled'];
        $integration = $this->integration([
            'Contact' => ['email' => 'qa@example.test'],
            'Company' => $company,
            'Deal' => $deal,
        ]);
        $integration->push($this->createMock(Form::class), $client);

        self::assertSame([
            'GET /crm/objects/2026-09/contacts/qa%40example.test?idProperty=email',
            'PATCH /crm/objects/2026-09/contacts/101',
            'POST /crm/objects/2026-09/companies/search',
            'PATCH /crm/objects/2026-09/companies/202',
            'POST /crm/objects/2026-09/deals',
            'PUT /crm/objects/2026-09/contact/101/associations/default/company/202',
            'PUT /crm/objects/2026-09/deal/303/associations/default/contact/101',
            'PUT /crm/objects/2026-09/deal/303/associations/default/company/202',
        ], $this->requestTargets());
        self::assertSame([
            'filterGroups' => [['filters' => [['propertyName' => 'domain', 'operator' => 'EQ', 'value' => 'example.test']]]],
            'limit' => 2,
        ], $this->jsonBody(2));
        self::assertSame(['properties' => $company], $this->jsonBody(3));
        self::assertSame(['properties' => $deal], $this->jsonBody(4));
        foreach (\array_slice($this->history, 5) as ['request' => $request]) {
            self::assertSame('', (string) $request->getBody());
        }

        // Reuse the same integration for a submission without a mapped contact or deal.
        $this->setProperty($integration, 'mapContacts', false);
        $this->setProperty($integration, 'mapDeals', false);
        $client = $this->client(
            new Response(200, [], '{"results":[]}'),
            new Response(201, [], '{"id":"404"}'),
        );
        $integration->push($this->createMock(Form::class), $client);
        self::assertSame([
            'POST /crm/objects/2026-09/companies/search',
            'POST /crm/objects/2026-09/companies',
        ], $this->requestTargets());
        self::assertSame(['properties' => $company], $this->jsonBody(1));
    }

    public function testDealUpdateUsesTheConfiguredRecordId(): void
    {
        $client = $this->client(new Response(200, [], '{"id":"303"}'));
        $properties = ['dealstage' => 'contractsent'];
        $this->integration(['Deal' => $properties], '303')->push($this->createMock(Form::class), $client);

        self::assertSame(['PATCH /crm/objects/2026-09/deals/303'], $this->requestTargets());
        self::assertSame(['properties' => $properties], $this->jsonBody(0));
    }

    public function testContactConflictLooksUpTheExistingContactBeforeUpdating(): void
    {
        $client = $this->client(
            new Response(404),
            new Response(409),
            new Response(200, [], '{"id":"101"}'),
            new Response(200, [], '{"id":"101"}'),
        );
        $this->integration(['Contact' => ['email' => 'qa@example.test']])->push($this->createMock(Form::class), $client);

        self::assertSame([
            'GET /crm/objects/2026-09/contacts/qa%40example.test?idProperty=email',
            'POST /crm/objects/2026-09/contacts',
            'GET /crm/objects/2026-09/contacts/qa%40example.test?idProperty=email',
            'PATCH /crm/objects/2026-09/contacts/101',
        ], $this->requestTargets());
    }

    public function testAssociationErrorsInSuccessfulHttpResponsesAreReported(): void
    {
        $client = $this->client(
            new Response(201, [], '{"id":"101"}'),
            new Response(201, [], '{"id":"303"}'),
            new Response(200, [], '{"status":"COMPLETE","results":[],"numErrors":1}'),
        );
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('HubSpot could not associate deals with contacts.');
        $this->integration(['Contact' => ['firstname' => 'QA'], 'Deal' => ['dealname' => 'QA']])
            ->push($this->createMock(Form::class), $client)
        ;
    }

    public function testSavedHubSpotDescriptorStillLoadsTheLegacyIntegration(): void
    {
        $oldContainer = \Craft::$container;
        $oldApp = \Craft::$app;

        try {
            \Craft::$container = new Container();
            \Craft::$container->setSingleton(IntegrationTypeProvider::class, new IntegrationTypeProvider());
            $logger = $this->createMock(IntegrationLoggerProvider::class);
            $logger->method('getLogger')->willReturn(new NullLogger());
            \Craft::$container->setSingleton(IntegrationLoggerProvider::class, $logger);
            \Craft::$container->setSingleton(PropertyProvider::class, (new \ReflectionClass(PropertyProvider::class))->newInstanceWithoutConstructor());
            \Craft::$app = new class {
                public function getConfig(): self
                {
                    return $this;
                }

                public function getGeneral(): object
                {
                    return (object) ['securityKey' => 'test-security-key'];
                }
            };

            $model = new IntegrationModel([
                'id' => 42,
                'handle' => 'existingHubSpot',
                'type' => 'crm',
                'class' => 'Solspace\Freeform\Integrations\CRM\HubSpot\Versions\HubSpotV3',
                'metadata' => [
                    'accessToken' => 'existing-token',
                    'mapContacts' => true,
                    'contactMapping' => ['email' => ['type' => 'relation', 'value' => 'existing-email-uid']],
                ],
            ]);
            $event = new RegisterIntegrationTypesEvent();
            $event->addType($model->class)->addType(HubSpotServiceKey::class);
            $types = $event->getTypes();

            $integration = $model->getIntegrationObject();
            self::assertInstanceOf(HubSpotV3::class, $integration);
            self::assertSame(42, $integration->getId());
            self::assertSame('existing-token', $integration->getAccessToken());
            self::assertSame('https://api.hubapi.com/crm/v3', $integration->getApiRootUrl());
            self::assertSame('existing-email-uid', (new \ReflectionProperty(HubSpotV3::class, 'contactMapping'))->getValue($integration)->getMapping()[0]->getValue());
            self::assertSame('HubSpot', $types[$model->class]->name);
            self::assertSame('HubSpot (Service Key)', $types[HubSpotServiceKey::class]->name);
        } finally {
            \Craft::$container = $oldContainer;
            \Craft::$app = $oldApp;
        }
    }

    private function integration(array $records, ?string $dealId = null): HubSpotServiceKey
    {
        $type = (new IntegrationTypeProvider())->getTypeDefinition(HubSpotServiceKey::class);
        $integration = $this->getMockBuilder(HubSpotServiceKey::class)
            ->setConstructorArgs([1, null, null, null, true, false, 'hubSpot', 'HubSpot', $type, new NullLogger()])
            ->onlyMethods(['getProcessableFields'])
            ->getMock()
        ;

        $fieldDefinitions = [];
        foreach ($records as $category => $values) {
            $mapping = new FieldMapping();
            foreach ($values as $handle => $value) {
                $fieldDefinitions[$category][$handle] = new FieldObject($handle, $handle, FieldObject::TYPE_STRING, $category);
                $mapping->add($handle, FieldMapItem::TYPE_PRESET, $value);
            }

            $this->setProperty($integration, 'map'.$category.('Company' === $category ? '' : 's'), true);
            $this->setProperty($integration, strtolower($category).'Mapping', $mapping);
        }

        $integration->method('getProcessableFields')->willReturnCallback(static fn (string $category) => $fieldDefinitions[$category]);
        $this->setProperty($integration, 'dealRecordId', $dealId);
        $this->setProperty($integration, 'serviceKey', 'test-service-key');

        return $integration;
    }

    private function setProperty(HubSpotServiceKey $integration, string $property, mixed $value): void
    {
        $property = 'mapCompany' === $property ? 'mapCompanies' : $property;
        (new \ReflectionProperty(HubSpotServiceKey::class, $property))->setValue($integration, $value);
    }

    private function client(Response ...$responses): Client
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $event = new GetAuthorizedClientEvent($this->integration([]));
        (new \ReflectionClass(HubSpotClientConfiguration::class))->newInstanceWithoutConstructor()->configureClient($event);

        return new Client($event->getConfig() + ['handler' => $stack]);
    }

    private function requestTargets(): array
    {
        return array_map(
            static fn (array $entry) => $entry['request']->getMethod().' '.$entry['request']->getRequestTarget(),
            $this->history,
        );
    }

    private function jsonBody(int $requestIndex): array
    {
        return json_decode((string) $this->history[$requestIndex]['request']->getBody(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
