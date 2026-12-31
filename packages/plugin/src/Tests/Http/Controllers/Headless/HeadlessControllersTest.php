<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Headless;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Http\Controllers\Headless\FileUploadController;
use Solspace\Freeform\Http\Controllers\Headless\HeadlessController;
use Solspace\Freeform\Http\Controllers\Headless\MultipartSpikeController;
use Solspace\Freeform\Http\Controllers\Headless\ProfileSubmitController;
use Solspace\Freeform\Http\Controllers\Headless\StripePaymentController;
use Solspace\Freeform\Http\Controllers\Headless\SubmitController as HeadlessSubmitController;
use Solspace\Freeform\Http\Controllers\Submit\SubmitController;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Headless\HeadlessResponseHelper;
use Solspace\Freeform\Services\Headless\HeadlessSubmitService;

#[CoversClass(HeadlessController::class)]
#[CoversClass(FileUploadController::class)]
#[CoversClass(MultipartSpikeController::class)]
#[CoversClass(ProfileSubmitController::class)]
#[CoversClass(StripePaymentController::class)]
#[CoversClass(HeadlessSubmitController::class)]
class HeadlessControllersTest extends TestCase
{
    public function testDefaultCorsConfigMatchesTheYiiHeadlessFilter(): void
    {
        $config = HeadlessController::defaultCorsConfig(['https://app.test']);

        $this->assertSame(['GET', 'POST', 'OPTIONS'], $config['Access-Control-Request-Method']);
        $this->assertSame(['https://app.test'], $config['Origin']);
        $this->assertTrue($config['Access-Control-Allow-Credentials']);
        $this->assertSame(600, $config['Access-Control-Max-Age']);
        $this->assertContains('X-Freeform-Upload-Token', $config['Access-Control-Request-Headers']);
        $this->assertContains('Idempotency-Key', $config['Access-Control-Request-Headers']);

        $this->assertFalse(HeadlessController::defaultCorsConfig(['*'])['Access-Control-Allow-Credentials']);
    }

    public function testCorsConfigRendersPreflightHeadersThroughTheSharedTranslator(): void
    {
        $headers = SubmitController::toResponseHeaders(
            HeadlessController::defaultCorsConfig(['https://app.test']),
            'https://app.test',
            true,
        );

        $this->assertSame('https://app.test', $headers['Access-Control-Allow-Origin']);
        $this->assertSame('true', $headers['Access-Control-Allow-Credentials']);
        $this->assertSame('GET, POST, OPTIONS', $headers['Access-Control-Allow-Methods']);
        $this->assertStringContainsString('X-Freeform-Context', $headers['Access-Control-Allow-Headers']);
        $this->assertSame('600', $headers['Access-Control-Max-Age']);

        // Origins that are not allowed get no CORS grant.
        $this->assertSame(
            ['Vary' => 'Origin'],
            SubmitController::toResponseHeaders(HeadlessController::defaultCorsConfig(['https://app.test']), 'https://evil.test', true),
        );
    }

    public function testStatusForPayload(): void
    {
        $this->assertSame(200, HeadlessController::statusForPayload(['success' => true]));
        $this->assertSame(200, HeadlessController::statusForPayload([]));
        $this->assertSame(400, HeadlessController::statusForPayload(['success' => false]));
        $this->assertSame(404, HeadlessController::statusForPayload(['success' => false], 404));
        $this->assertSame(201, HeadlessController::statusForPayload(['success' => true], 201));
    }

    public function testSubmitStatus(): void
    {
        $this->assertSame(200, HeadlessController::submitStatus(['success' => true]));
        $this->assertSame(422, HeadlessController::submitStatus(['success' => false, 'status' => 'validation_failed']));
        $this->assertSame(422, HeadlessController::submitStatus(['success' => false]));
        $this->assertSame(501, HeadlessController::submitStatus(['success' => false, 'status' => 'not_implemented']));
    }

    public function testErrorEnvelope(): void
    {
        $this->assertSame(
            ['success' => false, 'message' => 'Headless API is not enabled.', 'errors' => []],
            HeadlessController::errorEnvelope('Headless API is not enabled.'),
        );
    }

    public function testProtectedOverridesForceHiddenAndLockedDefaultsOnly(): void
    {
        $overrides = ProfileSubmitController::protectedOverrides(
            ['eventId' => 12, 'tier' => 'gold', 'note' => 'x'],
            ['eventId', 'missing'],
            ['tier', 'eventId'],
        );

        $this->assertSame(['eventId' => 12, 'tier' => 'gold'], $overrides);
        $this->assertSame([], ProfileSubmitController::protectedOverrides(['a' => 1], [], []));
    }

    public function testUploadTokenPrefersHeaderThenBodyThenGenerates(): void
    {
        $generate = static fn () => 'generated';

        $this->assertSame('header-token', FileUploadController::resolveUploadToken(' header-token ', 'body', $generate));
        $this->assertSame('body', FileUploadController::resolveUploadToken(null, ' body ', $generate));
        $this->assertSame('body', FileUploadController::resolveUploadToken('  ', 'body', $generate));
        $this->assertSame('generated', FileUploadController::resolveUploadToken('', null, $generate));
        $this->assertSame('generated', FileUploadController::resolveUploadToken(null, ['x'], $generate));
    }

    public function testSubmittedCsrfPrefersHeader(): void
    {
        $this->assertSame('h', FileUploadController::resolveSubmittedCsrf('h', 'b'));
        $this->assertSame('b', FileUploadController::resolveSubmittedCsrf(null, 'b'));
        $this->assertSame('b', FileUploadController::resolveSubmittedCsrf('', 'b'));
        $this->assertNull(FileUploadController::resolveSubmittedCsrf(null, null));
    }

    public function testStripeCheckpointPayloadRequiresBothStrings(): void
    {
        $this->assertSame(
            ['integration' => 'hash', 'paymentIntentId' => 'pi_1', 'paymentIntentClientSecret' => 'checkout-secret'],
            StripePaymentController::extractCheckpointPayload(['integration' => 'hash', 'paymentIntentId' => 'pi_1', 'paymentIntentClientSecret' => 'checkout-secret', 'x' => 1]),
        );
        $this->assertNull(StripePaymentController::extractCheckpointPayload(['integration' => 'hash']));
        $this->assertNull(StripePaymentController::extractCheckpointPayload(['integration' => ['h'], 'paymentIntentId' => 'pi_1']));
        $this->assertNull(StripePaymentController::extractCheckpointPayload([]));
    }

    public function testStripeHashIdsDefaultToZero(): void
    {
        $this->assertSame([3, 4, 5], StripePaymentController::normalizeHashIds([3, '4', 5, 6]));
        $this->assertSame([3, 0, 0], StripePaymentController::normalizeHashIds([3]));
        $this->assertSame([0, 0, 0], StripePaymentController::normalizeHashIds([]));
    }

    public function testSpikeConclusion(): void
    {
        $with = MultipartSpikeController::buildConclusion(
            ['a' => 1],
            ['file' => ['name' => ['a.png']]],
            ['name' => ['file' => ['a.png']]],
        );
        $this->assertTrue($with['freeformJsonReadable']);
        $this->assertTrue($with['filesNamespacePresent']);
        $this->assertSame(['file'], $with['handlesExtracted']);
        $this->assertStringContainsString('remapFilesToFieldHandles', $with['recommendation']);

        $without = MultipartSpikeController::buildConclusion(null, [], null);
        $this->assertFalse($without['freeformJsonReadable']);
        $this->assertFalse($without['filesNamespacePresent']);
        $this->assertStringContainsString('Send multipart', $without['recommendation']);
    }

    public function testSpikeFileSummary(): void
    {
        $this->assertSame(
            ['doc' => ['count' => 2, 'names' => ['a.pdf', 'b.pdf']], 'empty' => ['count' => 0, 'names' => []]],
            MultipartSpikeController::summarizeFiles(['doc' => ['name' => ['a.pdf', 'b.pdf']], 'empty' => []]),
        );
    }

    public function testHeadlessSubmitControllerDelegatesToHeadlessSubmitService(): void
    {
        $form = $this->createStub(Form::class);

        $access = $this->createMock(HeadlessAccessService::class);
        $access->expects($this->once())->method('resolveCorsOrigins')->with('contact', null)->willReturn(['*']);
        $access->expects($this->once())->method('requireEnabled');
        $access->expects($this->once())->method('requireSubmitAccess')->with($form);

        $forms = $this->createMock(FormsService::class);
        $forms->expects($this->once())->method('getFormByHandle')->with('contact')->willReturn($form);

        $responses = $this->createMock(HeadlessResponseHelper::class);
        $responses->expects($this->once())->method('noStoreHeaders')->willReturn(['Cache-Control' => 'no-store']);

        $dispatcher = new FreeformDispatcher($this->createStub(Dispatcher::class));

        $submissions = $this->createMock(HeadlessSubmitService::class);
        $submissions->expects($this->once())
            ->method('submit')
            ->with($form, $this->isInstanceOf(Request::class))
            ->willReturn(['success' => true, 'status' => 'submitted', 'complete' => true])
        ;

        $controller = new HeadlessSubmitController($access, $responses, $forms, $dispatcher, $submissions);
        $request = Request::create('/freeform/api/forms/contact/submit', 'POST');

        $response = $controller($request, 'contact');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(
            ['success' => true, 'status' => 'submitted', 'complete' => true],
            json_decode((string) $response->getContent(), true),
        );
    }
}
