<?php

namespace Solspace\Freeform\Tests\Services\Headless;

use Carbon\Carbon;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Services\Headless\HeadlessResponseHelper;
use Solspace\Freeform\Services\Headless\HeadlessStateService;
use Solspace\Freeform\Services\Headless\Profile\HeadlessProfile;

#[CoversClass(HeadlessResponseHelper::class)]
class HeadlessResponseHelperTest extends TestCase
{
    private HeadlessResponseHelper $helper;

    protected function setUp(): void
    {
        $this->helper = new HeadlessResponseHelper(
            $this->createMock(HeadlessStateService::class),
        );
    }

    public function testApplyNoStoreSetsCacheControl(): void
    {
        $response = new Response();

        $this->helper->applyNoStore($response);

        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function testApplyPublicManifestCacheSetsEtagAndMaxAge(): void
    {
        $response = new Response();

        $form = $this->createMock(Form::class);
        $form->method('getUid')->willReturn('uid-abc');
        $form->method('getDateUpdated')->willReturn(Carbon::createFromTimestamp(1700000000));

        $this->helper->applyPublicManifestCache($response, $form);

        self::assertSame('max-age=300, public', $response->headers->get('Cache-Control'));
        self::assertSame('"freeform-form-uid-abc-1700000000"', $response->headers->get('ETag'));
        self::assertSame('Origin', $response->headers->get('Vary'));
    }

    public function testApplyProfileManifestCacheUsesProfileSetting(): void
    {
        $response = new Response();

        $profile = new HeadlessProfile(
            name: 'event-registration',
            formHandle: 'contactForm',
            cache: 'private, no-store',
        );

        $this->helper->applyProfileManifestCache($response, $profile);

        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('Origin', $response->headers->get('Vary'));
    }

    public function testBuildManifestEtagIncludesUidAndUpdatedTimestamp(): void
    {
        $form = $this->createMock(Form::class);
        $form->method('getUid')->willReturn('form-uid');
        $form->method('getDateUpdated')->willReturn(Carbon::createFromTimestamp(1700000000));

        self::assertSame(
            '"freeform-form-form-uid-1700000000"',
            $this->helper->buildManifestEtag($form)
        );
    }

    public function testBuildSubmitResponseNotImplemented(): void
    {
        $form = $this->createMock(Form::class);
        $result = $this->helper->buildSubmitResponse($form, 'saveDraft', true);

        self::assertFalse($result['success']);
        self::assertSame('not_implemented', $result['status']);
        self::assertFalse($result['complete']);
        self::assertContains('This intent is not implemented yet.', $result['errors']['form']);
    }

    public function testHeaderSetsAreFrameworkAgnosticAndMatchApplyMethods(): void
    {
        self::assertSame(['Cache-Control' => 'no-store'], $this->helper->noStoreHeaders());

        $form = $this->createMock(Form::class);
        $form->method('getUid')->willReturn('uid-abc');
        $form->method('getDateUpdated')->willReturn(Carbon::createFromTimestamp(1700000000));

        self::assertSame(
            [
                'Cache-Control' => 'public, max-age=300',
                'ETag' => '"freeform-form-uid-abc-1700000000"',
                'Vary' => 'Origin',
            ],
            $this->helper->publicManifestCacheHeaders($form),
        );

        $profile = new HeadlessProfile(name: 'p', formHandle: 'f', cache: 'private, no-store');
        self::assertSame(
            ['Cache-Control' => 'private, no-store', 'Vary' => 'Origin'],
            $this->helper->profileManifestCacheHeaders($profile),
        );
    }
}
