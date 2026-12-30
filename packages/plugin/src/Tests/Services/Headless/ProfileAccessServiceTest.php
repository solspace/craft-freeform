<?php

namespace Solspace\Freeform\Tests\Services\Headless;

use craft\services\Security;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\Profile\HeadlessProfile;
use Solspace\Freeform\Services\Headless\Profile\HeadlessProfileRegistry;
use Solspace\Freeform\Services\Headless\Profile\ProfileAccessService;
use Solspace\Freeform\Services\Headless\Profile\ProfileContextToken;
use Solspace\Freeform\Services\Headless\Profile\ProfilePropertyExtractor;
use yii\helpers\StringHelper;
use yii\web\ForbiddenHttpException;
use yii\web\Request;

#[CoversClass(ProfileAccessService::class)]
#[CoversClass(ProfileContextToken::class)]
class ProfileAccessServiceTest extends TestCase
{
    private const PROPERTIES = ['event' => ['type' => 'int', 'required' => true]];

    private mixed $previousApp;
    private ProfileAccessService $access;
    private ProfileContextToken $tokens;
    private string $formUid = 'test-form';

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        \Craft::$app = new class {
            public Request $request;
            public int $siteId = 1;

            public function getRequest(): Request
            {
                return $this->request;
            }

            public function getSecurity(): Security
            {
                return new Security();
            }

            public function getConfig(): self
            {
                return $this;
            }

            public function getGeneral(): object
            {
                return (object) ['securityKey' => 'freeform-test-fixture-key', 'blowfishHashCost' => 13];
            }

            public function getSites(): self
            {
                return $this;
            }

            public function getCurrentSite(): object
            {
                return (object) ['id' => $this->siteId];
            }

            public function getUser(): self
            {
                return $this;
            }

            public function getIdentity(): null
            {
                return null;
            }
        };

        $registry = $this->createStub(HeadlessProfileRegistry::class);
        $registry->method('get')->willReturnCallback(static fn (string $name) => new HeadlessProfile(
            name: $name,
            formHandle: 'eventSignup',
            requiresSignedToken: 'open' !== $name,
            properties: self::PROPERTIES,
        ));
        $form = $this->createStub(Form::class);
        $form->method('getUid')->willReturnCallback(fn () => $this->formUid);
        $forms = $this->createStub(FormsService::class);
        $forms->method('getFormByHandle')->willReturn($form);
        $properties = new ProfilePropertyExtractor();
        $this->tokens = new ProfileContextToken($registry, $properties, $forms);
        $this->access = new ProfileAccessService($registry, $properties, $this->tokens);
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    #[TestWith(['authorizeManifest', 'header'])]
    #[TestWith(['authorizeManifest', 'query'])]
    #[TestWith(['authorizeSubmit', 'header'])]
    #[TestWith(['authorizeSubmit', 'body'])]
    #[TestWith(['authorizeSubmit', 'multipart'])]
    public function testSignedProfileAcceptsTheIssuedToken(string $authorize, string $source): void
    {
        $token = $this->tokens->issue('restricted', ['event' => 42]);
        $this->setRequest($source, $token);

        self::assertSame(['event' => 42], $this->access->{$authorize}('restricted')['properties']);
    }

    #[TestWith(['authorizeManifest', null])]
    #[TestWith(['authorizeManifest', 'placeholder'])]
    #[TestWith(['authorizeSubmit', null])]
    #[TestWith(['authorizeSubmit', 'placeholder'])]
    public function testSignatureRequiredOnlyOnProtectedProfiles(string $authorize, ?string $token): void
    {
        $this->setRequest('header', $token);
        self::assertSame(['event' => 42], $this->access->{$authorize}('open')['properties']);

        $this->expectException(ForbiddenHttpException::class);
        $this->access->{$authorize}('restricted');
    }

    #[TestWith(['profile'])]
    #[TestWith(['form'])]
    #[TestWith(['site'])]
    #[TestWith(['properties'])]
    #[TestWith(['expiry'])]
    public function testTokenMustMatchTheCurrentContext(string $different): void
    {
        $token = $this->tokens->issue('restricted', ['event' => 42]);
        if ('form' === $different) {
            $this->formUid = 'replacement-form';
        }
        if ('site' === $different) {
            \Craft::$app->siteId = 2;
        }
        if ('expiry' === $different) {
            $token = $this->expire($token);
        }
        $this->setRequest('header', $token, 'properties' === $different ? '43' : '42');

        $this->expectException(ForbiddenHttpException::class);
        $this->access->authorizeSubmit('profile' === $different ? 'different-profile' : 'restricted');
    }

    private function setRequest(string $source, ?string $token, string $event = '42'): void
    {
        $request = new Request();
        $request->setQueryParams(['properties' => ['event' => $event]]);
        $request->setBodyParams([]);
        if (null !== $token) {
            match ($source) {
                'header' => $request->getHeaders()->set('X-Freeform-Context', $token),
                'query' => $request->setQueryParams(['properties' => ['event' => $event], 'contextToken' => $token]),
                'body' => $request->setBodyParams(['context' => ['token' => $token]]),
                'multipart' => $request->setBodyParams(['_freeform' => json_encode(['context' => ['token' => $token]], \JSON_THROW_ON_ERROR)]),
            };
        }
        \Craft::$app->request = $request;
    }

    private function expire(string $token): string
    {
        $key = (new \ReflectionMethod(ProfileContextToken::class, 'getSigningKey'))->invoke($this->tokens);
        $security = \Craft::$app->getSecurity();
        $claims = json_decode($security->validateData(StringHelper::base64UrlDecode($token), $key), true, flags: \JSON_THROW_ON_ERROR);
        $claims['expires'] = time() - 1;

        return rtrim(StringHelper::base64UrlEncode($security->hashData(json_encode($claims, \JSON_THROW_ON_ERROR), $key)), '=');
    }
}
