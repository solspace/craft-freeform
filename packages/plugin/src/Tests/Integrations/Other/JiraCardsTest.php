<?php

namespace Solspace\Freeform\Tests\Integrations\Other;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Integrations\IntegrationsBundle;
use Solspace\Freeform\Events\Integrations\CrmIntegrations\ProcessValueEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\Other\Jira\Cards\JiraCards;
use Solspace\Freeform\Integrations\Other\Jira\EventListeners\JiraArrayProcessor;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;

/**
 * @coversNothing
 */
final class JiraCardsTest extends TestCase
{
    #[DataProvider('labelMappings')]
    public function testJiraLabelsAfterSharedArrayProcessing(mixed $value, array $expected): void
    {
        $event = new ProcessValueEvent(
            $this->jira('QA'),
            $this->createMock(Form::class),
            new FieldObject('labels', 'Labels', FieldObject::TYPE_ARRAY, 'card'),
            null,
            $value,
        );
        $shared = (new \ReflectionClass(IntegrationsBundle::class))->newInstanceWithoutConstructor();
        $jira = (new \ReflectionClass(JiraArrayProcessor::class))->newInstanceWithoutConstructor();

        $shared->processValue($event);
        $jira->processValue($event);

        self::assertSame($expected, $event->getValue());
    }

    public static function labelMappings(): iterable
    {
        yield 'comma-separated text' => ['plump,cheese, taco', ['plump', 'cheese', 'taco']];

        yield 'single label' => ['customer-request', ['customer-request']];

        yield 'selected values' => [['plump', 'cheese', 'taco'], ['plump', 'cheese', 'taco']];

        yield 'duplicates and empty entries' => ['plump, ,plump, taco,', ['plump', 'taco']];

        yield 'empty mapping' => ['', []];
    }

    public function testFieldDiscoveryKeepsSavedIssueTypeNamesAcrossPages(): void
    {
        $requests = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(body: '{"issueTypes":[{"id":"1","name":"Bug","description":"A defect"}],"startAt":0,"total":2}'),
            new Response(body: '{"issueTypes":[{"id":"2","name":"Task"}],"startAt":1,"total":2}'),
            new Response(body: '[]'), // Users
            new Response(body: '[]'), // Priorities
            new Response(body: '{"values":[],"total":0}'), // Components
            new Response(body: '{"values":[],"total":0}'), // Versions
        ]));
        $stack->push(Middleware::history($requests));

        $fields = $this->jira('QA')->fetchFields('card', new Client(['handler' => $stack]));
        $fields = array_combine(array_map(static fn (FieldObject $field) => $field->getHandle(), $fields), $fields);
        $issueType = $fields['issuetype'];

        self::assertSame(JiraCards::TYPE_NAME_MAP, $issueType->getType());
        self::assertSame(['Bug', 'Task'], array_column($issueType->getOptions()->all(), 'key'));
        self::assertArrayHasKey('summary', $fields);
        self::assertSame('/ex/jira/site/rest/api/3/issue/createmeta/QA/issuetypes', $requests[0]['request']->getUri()->getPath());
        self::assertSame('startAt=1', $requests[1]['request']->getUri()->getQuery());
    }

    public function testConfiguredProjectIsPreservedAndBlankProjectSearchUsesCreatePermission(): void
    {
        $requests = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(body: '{"values":[{"key":"FIRST"}]}'),
        ]));
        $stack->push(Middleware::history($requests));
        $client = new Client(['handler' => $stack]);

        $configured = $this->jira('SAVED');
        $configured->populateParameters($client);
        self::assertSame('SAVED', $configured->getProjectKey());
        self::assertSame([], $requests);

        $blank = $this->jira('');
        $blank->populateParameters($client);
        self::assertSame('FIRST', $blank->getProjectKey());
        self::assertSame('/ex/jira/site/rest/api/3/project/search', $requests[0]['request']->getUri()->getPath());
        parse_str($requests[0]['request']->getUri()->getQuery(), $query);
        self::assertSame(['action' => 'create', 'maxResults' => '1'], $query);
    }

    public function testIncompleteResponseCannotReplaceCachedIssueTypeOptions(): void
    {
        $client = new Client(['handler' => new MockHandler([
            new Response(body: '{"issueTypes":[{"id":"1","name":"Bug"}],"startAt":0,"total":2}'),
            new Response(body: '{"issueTypes":[],"startAt":1,"total":2}'),
        ])]);

        $this->expectException(IntegrationException::class);
        $this->jira('QA')->fetchFields('card', $client);
    }

    private function jira(string $projectKey): JiraCards
    {
        $jira = new JiraCards(1, null, null, null, true, false, 'jira', 'Jira', new Type('Jira', Type::TYPE_OTHER), new NullLogger());
        $jira->setCloudId('site');

        return $jira->setProjectKey($projectKey);
    }
}
