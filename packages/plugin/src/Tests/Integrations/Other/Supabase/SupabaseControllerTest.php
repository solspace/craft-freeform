<?php

namespace Solspace\Freeform\Tests\Integrations\Other\Supabase;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Http\Controllers\Integrations\SupabaseController;
use Solspace\Freeform\Integrations\Other\Supabase\Supabase;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Integrations\CrmService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

#[CoversClass(SupabaseController::class)]
class SupabaseControllerTest extends TestCase
{
    use UsesCraft6Container;

    protected function setUp(): void
    {
        (new \ReflectionProperty(app(), 'isRunningInConsole'))->setValue(app(), true);
    }

    public function testMissingTableReturnsEmptyPayload(): void
    {
        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::once())->method('getFormById')->with(99)->willReturn($this->createMock(Form::class));

        $integration = $this->getMockBuilder(Supabase::class)->disableOriginalConstructor()->getMock();
        $integrations = $this->createMock(IntegrationsService::class);
        $integrations->expects(self::once())->method('getIntegrationObjectById')->with(1)->willReturn($integration);

        $crm = $this->createMock(CrmService::class);
        $crm->expects(self::never())->method('getFields');

        $controller = $this->controller($forms, $integrations, $crm);
        $response = $controller->fields(Request::create('/', 'GET', [
            'formId' => 99,
            'integrationId' => 1,
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('[]', $response->getContent());
    }

    public function testMappingUsesSelectedTableAndParsesRefresh(): void
    {
        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::once())->method('getFormById')->with(99)->willReturn($this->createMock(Form::class));

        $integration = $this->getMockBuilder(Supabase::class)->disableOriginalConstructor()->onlyMethods(['getSchema'])->getMock();
        $integration->method('getSchema')->willReturn('public');

        $integrations = $this->createMock(IntegrationsService::class);
        $integrations->expects(self::once())->method('getIntegrationObjectById')->with(1)->willReturn($integration);

        $crm = $this->createMock(CrmService::class);
        $crm->expects(self::once())->method('getFields')->with($integration, 'public.new_table', false)
            ->willReturn([new FieldObject('email', 'Email', 'string', 'public.new_table', true)])
        ;

        $controller = $this->controller($forms, $integrations, $crm);
        $response = $controller->fields(Request::create('/', 'GET', [
            'formId' => 99,
            'integrationId' => 1,
            'table' => 'new_table',
            'refresh' => 'false',
        ]));

        $payload = json_decode($response->getContent(), true);
        self::assertSame('email', $payload[0]['id']);
        self::assertTrue($payload[0]['required']);
    }

    private function controller(FormsService $forms, IntegrationsService $integrations, CrmService $crm): SupabaseController
    {
        if (!\function_exists('app') || !app()->bound(Serializer::class)) {
            if (!\function_exists('app')) {
                self::markTestSkipped('Laravel app() unavailable');
            }
            app()->instance(Serializer::class, new Serializer([new ObjectNormalizer()], [new JsonEncoder()]));
        }

        return new SupabaseController(
            $this->createMock(IntegrationClientProvider::class),
            $forms,
            $integrations,
            $crm,
        );
    }
}
