<?php

namespace Solspace\Freeform\Tests\Integrations\CRM\Pipedrive;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\CRM\Pipedrive\BasePipedriveIntegration;
use Solspace\Freeform\Integrations\CRM\Pipedrive\PipedriveV2Fields;
use Solspace\Freeform\Integrations\CRM\Pipedrive\Versions\PipedriveV1;
use Solspace\Freeform\Integrations\CRM\Pipedrive\Versions\PipedriveV2;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;

#[CoversClass(BasePipedriveIntegration::class)]
#[CoversClass(PipedriveV1::class)]
#[CoversClass(PipedriveV2::class)]
#[CoversClass(PipedriveV2Fields::class)]
class PipedriveV2Test extends TestCase
{
    private const DOMAIN = 'https://freeform-sandbox.pipedrive.test';
    private const MULTI_OPTION = '0123456789abcdef0123456789abcdef01234567';
    private const MONETARY = '1234567890abcdef1234567890abcdef12345678';

    private array $requests = [];

    public function testVersionsHaveSeparateDefinitionsAndShareOAuthConfiguration(): void
    {
        $provider = new IntegrationTypeProvider();
        $v1Type = $provider->getTypeDefinition(PipedriveV1::class);
        $v2Type = $provider->getTypeDefinition(PipedriveV2::class);
        self::assertSame(['Pipedrive', 'v1', 'PipedriveV1'], [$v1Type->name, $v1Type->version, $v1Type->shortName]);
        self::assertSame(['Pipedrive', 'v2', 'PipedriveV2'], [$v2Type->name, $v2Type->version, $v2Type->shortName]);
        self::assertNotSame($v1Type->readme, $v2Type->readme);
        self::assertSame($v2Type->shortName, $v1Type->settingsWarningReplacement);
        self::assertStringContainsString('id="'.$v1Type->settingsWarningInstructions.'"', $v1Type->getReadmeContent());
        self::assertNull($v2Type->settingsWarning);

        $v1 = new PipedriveV1(1, null, null, null, true, false, 'pipedrive', 'Pipedrive', $v1Type, new NullLogger());
        $v2 = $this->integration();
        $v1->setApiDomain(self::DOMAIN);
        self::assertSame(self::DOMAIN.'/api/v1', $v1->getApiRootUrl());
        self::assertSame(self::DOMAIN.'/api/v2', $v2->getApiRootUrl());
        self::assertSame($v1->getAuthorizeUrl(), $v2->getAuthorizeUrl());
        self::assertSame($v1->getAccessTokenUrl(), $v2->getAccessTokenUrl());

        $client = $this->client(
            $this->response(['id' => 9]),
            $this->response([
                ['key' => 'name', 'name' => 'Name', 'field_type' => 'varchar', 'mandatory_flag' => true],
            ]),
            $this->response([
                ['key' => 'title', 'name' => 'Title', 'field_type' => 'varchar', 'mandatory_flag' => true],
            ]),
        );
        self::assertTrue($v2->checkConnection($client));
        self::assertSame(['name'], array_keys($this->indexFields($v1->fetchFields('Person', $client))));
        self::assertSame(['title', 'note'], array_keys($this->indexFields($v2->fetchFields('Lead', $client))));
        self::assertSame(['GET /api/v1/users/me', 'GET /api/v1/personFields', 'GET /api/v1/dealFields'], $this->routes());
    }

    public function testFetchFieldsReadsEveryPageAndKeepsWritableFieldsAndOptions(): void
    {
        $integration = $this->integration();
        $client = $this->client(
            $this->response([
                ['field_code' => 'title', 'field_name' => 'Title', 'field_type' => 'varchar', 'is_custom_field' => false],
                ['field_code' => 'add_time', 'field_name' => 'Creation time', 'field_type' => 'date', 'is_custom_field' => false],
                ['field_code' => self::MULTI_OPTION, 'field_name' => 'Options', 'field_type' => 'set', 'is_custom_field' => true,
                    'required_fields' => ['enabled' => true], 'options' => [['id' => 15, 'label' => 'First']]],
            ], additionalData: ['next_cursor' => 'page+2']),
            $this->response([
                ['field_code' => self::MONETARY, 'field_name' => 'Amount', 'field_type' => 'monetary', 'is_custom_field' => true],
            ]),
        );

        $fields = $this->indexFields($integration->fetchFields('Deal', $client));
        self::assertSame(['GET /api/v2/dealFields', 'GET /api/v2/dealFields'], $this->routes());
        self::assertSame(['include_fields' => 'required_fields', 'limit' => '500', 'cursor' => 'page+2'], $this->query(1));
        self::assertArrayNotHasKey('add_time', $fields);
        self::assertTrue($fields['title']->isRequired());
        self::assertTrue($fields[self::MULTI_OPTION]->isRequired());
        self::assertSame(15, $fields[self::MULTI_OPTION]->getOptions()->getIterator()->current()->key);
        self::assertSame('Amount (Currency)', $fields[self::MONETARY.'_currency']->getLabel());
        self::assertArrayHasKey('note', $fields);
    }

    public function testFetchFieldsOmitsRequiredMetadataWhenThePlanDisablesTheFeature(): void
    {
        $client = $this->client(
            new Response(403, [], json_encode([
                'success' => false,
                'error' => "Including 'required_fields' is not allowed as the feature is disabled.",
            ], \JSON_THROW_ON_ERROR)),
            $this->response([
                ['field_code' => 'name', 'field_name' => 'Full name', 'is_custom_field' => false],
            ], additionalData: ['next_cursor' => 'next']),
            $this->response([
                ['field_code' => 'email', 'field_name' => 'Email', 'is_custom_field' => false],
            ]),
        );

        $fields = $this->indexFields($this->integration()->fetchFields('Person', $client));

        self::assertSame('Full name', $fields['name']->getLabel());
        self::assertTrue($fields['name']->isRequired());
        self::assertArrayHasKey('emails', $fields);
        self::assertSame(['include_fields' => 'required_fields', 'limit' => '500'], $this->query(0));
        self::assertSame(['limit' => '500'], $this->query(1));
        self::assertSame(['limit' => '500', 'cursor' => 'next'], $this->query(2));
    }

    public function testCreatesOrganizationPersonAndDealAndPreservesLegacyLeadAndNoteRoutes(): void
    {
        $integration = $this->integration([
            'Organization' => ['name' => 'Example', 'address' => '1 Main Street'],
            'Person' => ['name' => 'Synthetic Contact', 'emails' => 'test@example.com', 'phones' => '+1 204 555 0100'],
            'Lead' => ['title' => 'Example lead', 'note' => 'Lead note'],
            'Deal' => ['title' => 'Example deal', 'value' => '0', 'note' => 'Deal note', self::MULTI_OPTION => '15, 20',
                self::MONETARY => '-123.45', self::MONETARY.'_currency' => 'CAD'],
        ], userId: 7, stageId: 8);
        $client = $this->client(
            $this->response(['id' => 10], 201),
            $this->response(['id' => 20], 201),
            $this->response(['id' => 'lead-id'], 201),
            $this->response(['id' => 30], 201),
            $this->response(['id' => 40], 201),
            $this->response(['id' => 50], 201),
        );

        $integration->push($this->createStub(Form::class), $client);

        self::assertSame([
            'POST /api/v2/organizations', 'POST /api/v2/persons', 'POST /api/v1/leads',
            'POST /api/v1/notes', 'POST /api/v2/deals', 'POST /api/v1/notes',
        ], $this->routes());
        self::assertSame(['name' => 'Example', 'address' => ['value' => '1 Main Street'], 'owner_id' => 7], $this->body(0));
        self::assertSame([
            'name' => 'Synthetic Contact',
            'emails' => [['value' => 'test@example.com', 'primary' => true]],
            'phones' => [['value' => '+1 204 555 0100', 'primary' => true]],
            'owner_id' => 7,
            'org_id' => 10,
        ], $this->body(1));
        self::assertSame(20, $this->body(2)['person_id']);
        self::assertSame(10, $this->body(2)['organization_id']);
        self::assertSame('lead-id', $this->body(3)['lead_id']);
        self::assertSame([
            'value' => 0,
            'title' => 'Example deal',
            'custom_fields' => [
                self::MULTI_OPTION => [15, 20],
                self::MONETARY => ['value' => -123.45, 'currency' => 'CAD'],
            ],
            'owner_id' => 7,
            'stage_id' => 8,
            'person_id' => 20,
            'org_id' => 10,
        ], $this->body(4));
        self::assertSame(['content' => 'Deal note', 'deal_id' => 40, 'pinned_to_deal_flag' => '1'], $this->body(5));
    }

    public function testReusesAnExactOrganizationMatchAndPatchesTheMatchedPerson(): void
    {
        $integration = $this->integration([
            'Organization' => ['name' => 'Exact organization'],
            'Person' => ['name' => 'Updated name', 'emails' => 'test+qa@example.com'],
            'Deal' => ['title' => 'Follow-up'],
        ], detectDuplicates: true);
        $client = $this->client(
            $this->response(['items' => [['item' => ['id' => 12]]]]),
            $this->response(['items' => [['item' => ['id' => 34]]]]),
            $this->response(['id' => 34]),
            $this->response(['id' => 56], 201),
        );

        $integration->push($this->createStub(Form::class), $client);

        self::assertSame([
            'GET /api/v2/itemSearch', 'GET /api/v2/itemSearch', 'PATCH /api/v2/persons/34', 'POST /api/v2/deals',
        ], $this->routes());
        self::assertSame(['term' => 'Exact organization', 'item_types' => 'organization', 'fields' => 'name', 'exact_match' => 'true', 'limit' => '1'], $this->query(0));
        self::assertSame(['term' => 'test+qa@example.com', 'item_types' => 'person', 'fields' => 'email', 'exact_match' => 'true', 'limit' => '1'], $this->query(1));
        self::assertSame(['name' => 'Updated name', 'org_id' => 12], $this->body(2));
        self::assertSame(['title' => 'Follow-up', 'person_id' => 34, 'org_id' => 12], $this->body(3));
    }

    public function testAnEmptySearchCanCreateButAnInvalidSearchCannot(): void
    {
        $integration = $this->integration(['Person' => ['name' => 'Example', 'emails' => 'test@example.com']], detectDuplicates: true);
        $form = $this->createStub(Form::class);
        $integration->push($form, $this->client(
            $this->response(['items' => []]),
            $this->response(['id' => 3], 201),
        ));
        self::assertSame(['GET /api/v2/itemSearch', 'POST /api/v2/persons'], $this->routes());

        try {
            $integration->push($form, $this->client($this->response(['items' => [['item' => []]]])));
            self::fail('Malformed search results must stop the submission.');
        } catch (IntegrationException) {
            self::assertSame(['GET /api/v2/itemSearch'], $this->routes());
        }
    }

    public function testProviderSearchErrorsPreventCreation(): void
    {
        $integration = $this->integration(['Person' => ['emails' => 'test@example.com']], detectDuplicates: true);

        try {
            $integration->push($this->createStub(Form::class), $this->client(new Response(503)));
            self::fail('HTTP errors must stop the submission.');
        } catch (ServerException) {
            self::assertSame(['GET /api/v2/itemSearch'], $this->routes());
        }
    }

    public function testMissingEntityIdPreventsDependentWrites(): void
    {
        $integration = $this->integration([
            'Organization' => ['name' => 'Example'],
            'Person' => ['name' => 'Example person'],
        ]);

        try {
            $integration->push($this->createStub(Form::class), $this->client($this->response([])));
            self::fail('Entity responses must contain an ID.');
        } catch (IntegrationException) {
            self::assertSame(['POST /api/v2/organizations'], $this->routes());
        }
    }

    private function integration(array $mappings = [], bool $detectDuplicates = false, ?int $userId = null, ?int $stageId = null): PipedriveV2
    {
        $integration = $this->getMockBuilder(PipedriveV2::class)
            ->setConstructorArgs([2, 10, 'uid', 'instance', true, false, 'pipedriveV2', 'Pipedrive v2', new Type('Pipedrive', Type::TYPE_CRM), new NullLogger()])
            ->onlyMethods(['getProcessableFields'])
            ->getMock()
        ;
        $integration->setApiDomain(self::DOMAIN.'/');

        $fields = [
            'Organization' => PipedriveV2Fields::define('Organization', []),
            'Person' => PipedriveV2Fields::define('Person', []),
            'Deal' => PipedriveV2Fields::define('Deal', [
                ['field_code' => 'value', 'field_type' => 'double', 'is_custom_field' => false],
                ['field_code' => self::MULTI_OPTION, 'field_type' => 'set', 'is_custom_field' => true],
                ['field_code' => self::MONETARY, 'field_type' => 'monetary', 'is_custom_field' => true],
            ]),
            'Lead' => [new FieldObject('title', 'Title', 'string', 'Lead'), new FieldObject('note', 'Note', 'string', 'Lead')],
        ];
        $integration->method('getProcessableFields')->willReturnCallback(fn ($category) => $this->indexFields($fields[$category]));

        $properties = [
            'detectDuplicates' => $detectDuplicates ? 'true' : 'false',
            'userId' => $userId,
            'stageId' => $stageId,
        ];
        foreach ($mappings as $category => $entries) {
            $handle = strtolower($category).'Mapping';
            $flag = 'map'.$category.(\in_array($category, ['Lead', 'Deal'], true) ? 's' : '');
            $mapping = new FieldMapping();
            foreach ($entries as $key => $value) {
                $mapping->add($key, FieldMapItem::TYPE_PRESET, $value);
            }

            $properties[$flag] = true;
            $properties[$handle] = $mapping;
        }

        foreach ($properties as $property => $value) {
            (new \ReflectionProperty(BasePipedriveIntegration::class, $property))->setValue($integration, $value);
        }

        return $integration;
    }

    private function indexFields(array $fields): array
    {
        $indexed = [];
        foreach ($fields as $field) {
            $indexed[$field->getHandle()] = $field;
        }

        return $indexed;
    }

    private function response(array $data, int $status = 200, array $additionalData = []): Response
    {
        return new Response($status, [], json_encode(['success' => true, 'data' => $data, 'additional_data' => $additionalData], \JSON_THROW_ON_ERROR));
    }

    private function client(Response ...$responses): Client
    {
        $this->requests = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->requests));

        return new Client(['handler' => $stack]);
    }

    private function routes(): array
    {
        return array_map(static fn ($transaction) => $transaction['request']->getMethod().' '.$transaction['request']->getUri()->getPath(), $this->requests);
    }

    private function query(int $request): array
    {
        parse_str($this->requests[$request]['request']->getUri()->getQuery(), $query);

        return $query;
    }

    private function body(int $request): array
    {
        return json_decode((string) $this->requests[$request]['request']->getBody(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
