<?php

namespace Solspace\Freeform\Tests\Services\Headless;

use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Site\Sites;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\Profile\HeadlessProfileRegistry;
use Solspace\Freeform\Services\Headless\Profile\ProfileAccessService;
use Solspace\Freeform\Services\Headless\Profile\ProfileContextToken;
use Solspace\Freeform\Services\Headless\Profile\ProfilePropertyExtractor;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[CoversClass(ProfileContextToken::class)]
#[CoversClass(ProfileAccessService::class)]
class ProfileContextTokenTest extends TestCase
{
    use UsesCraft6Container;

    public function testManifestAndSubmitRequireAValidTokenForTheSameContext(): void
    {
        config()->set('craft.freeform.headless.profiles.event', [
            'form' => 'eventForm',
            'requiresSignedToken' => true,
            'cache' => 'public, max-age=300',
            'properties' => ['eventId' => ['type' => 'int', 'required' => true]],
        ]);
        $sites = $this->createStub(Sites::class);
        $sites->method('getCurrentSite')->willReturn(new Site(['id' => 1]));
        app()->instance(Sites::class, $sites);
        $form = $this->createStub(Form::class);
        $form->method('getUid')->willReturn('event-form-uid');
        $forms = $this->createStub(FormsService::class);
        $forms->method('getFormByHandle')->willReturn($form);
        $registry = new HeadlessProfileRegistry();
        $extractor = new ProfilePropertyExtractor();
        $tokens = new ProfileContextToken($registry, $extractor, $forms);
        $access = new ProfileAccessService($registry, $extractor, $tokens);
        $token = $tokens->issue('event', ['eventId' => 42]);
        self::assertFalse($tokens->matches('invalid', $registry->get('event'), ['eventId' => 42]));

        $request = Request::create('/?properties[eventId]=42', server: ['HTTP_X_FREEFORM_CONTEXT' => $token]);
        app()->instance('request', $request);
        $context = $access->authorizeManifest('event');
        self::assertSame(['eventId' => 42], $context['properties']);
        self::assertSame('private, no-store', $context['profile']->getCacheControl());
        self::assertSame($context, $access->authorizeSubmit('event'));

        $request->query->set('properties', ['eventId' => 43]);
        $this->expectException(AccessDeniedHttpException::class);
        $access->authorizeSubmit('event');
    }
}
