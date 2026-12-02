<?php

namespace Solspace\Freeform\Tests\Integrations\Captchas;

use craft\services\Security;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\GraphQL\Resolvers\CaptchaResolver;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\Captchas\CaptchaEu\CaptchaEu;
use Solspace\Freeform\Integrations\Captchas\CaptchasBundle;
use Solspace\Freeform\Integrations\Captchas\Question\Question;

/**
 * @coversNothing
 */
class ChallengeIntegrationTest extends TestCase
{
    public function testGraphQLAcceptsNamedResponsesForMultipleCaptchas(): void
    {
        $form = $this->createStub(Form::class);
        $form->method('getGraphQLArguments')->willReturn([
            'captcha' => ['name' => 'g-recaptcha-response', 'value' => 'existing-token'],
            'captchas' => [
                ['name' => 'captcha-eu-response-main', 'value' => '{"solution":"example"}'],
                ['name' => 'freeform-captcha-answer-main', 'value' => '0'],
            ],
        ]);

        self::assertSame('existing-token', CaptchasBundle::getGraphQLResponse($form, 'g-recaptcha-response'));
        self::assertSame('{"solution":"example"}', CaptchasBundle::getGraphQLResponse($form, 'captcha-eu-response-main'));
        self::assertSame('0', CaptchasBundle::getGraphQLResponse($form, 'freeform-captcha-answer-main'));
        self::assertNull(CaptchasBundle::getGraphQLResponse($form, 'other'));
    }

    public function testQuestionListAcceptsAlternativesForTheSignedPromptOnly(): void
    {
        $security = $this->createStub(Security::class);
        $yiiSecurity = new \yii\base\Security();
        $security->method('hashData')->willReturnCallback(static fn ($value) => $yiiSecurity->hashData($value, 'qa'));
        $security->method('validateData')->willReturnCallback(static fn ($value) => $yiiSecurity->validateData($value, 'qa'));
        $question = $this->getMockBuilder(Question::class)
            ->setConstructorArgs([null, null, null, null, true, false, 'test', 'Question', new Type('Question', Type::TYPE_CAPTCHAS), new NullLogger()])
            ->onlyMethods(['getSecurity'])
            ->getMock()
        ;
        $question->method('getSecurity')->willReturn($security);
        (new \ReflectionProperty(Question::class, 'questions'))->setValue($question, [
            ['How many days are in a week?', '7, seven'],
            ['What is two plus two?', '4, four'],
        ]);

        $metadata = CaptchaResolver::getArguments($question);
        $isDays = 'How many days are in a week?' === $metadata['question'];
        $answer = $isDays ? ' SEVEN ' : ' FOUR ';
        $otherAnswer = $isDays ? 'four' : 'seven';
        self::assertArrayNotHasKey('answers', $metadata);
        self::assertSame($metadata, CaptchaResolver::getArguments($question));

        foreach ([
            [$answer, $metadata['challenge'], false],
            [$otherAnswer, $metadata['challenge'], true],
            [$answer, $metadata['challenge'].'tampered', true],
            [$answer, null, true],
        ] as [$submittedAnswer, $challenge, $rejected]) {
            $form = $this->postedForm($metadata['name'], json_encode(['answer' => $submittedAnswer, 'challenge' => $challenge]));
            $form->expects($rejected ? self::once() : self::never())->method('addError');
            $question->validate($form);
        }
    }

    #[DataProvider('captchaEuVerdicts')]
    public function testCaptchaEuSeparatesRejectedSolutionsFromProviderFailures(?bool $verdict, bool $showError, bool $markAsSpam): void
    {
        $captcha = $this->getMockBuilder(CaptchaEu::class)
            ->setConstructorArgs([null, null, null, null, true, false, 'test', 'Captcha.eu', new Type('Captcha.eu', Type::TYPE_CAPTCHAS), new NullLogger()])
            ->onlyMethods(['verify'])
            ->getMock()
        ;
        (new \ReflectionProperty(CaptchaEu::class, 'restKey'))->setValue($captcha, 'server-key');
        (new \ReflectionProperty(CaptchaEu::class, 'failureBehavior'))->setValue($captcha, 'send-to-spam');
        $metadata = CaptchaResolver::getArguments($captcha);
        self::assertStringNotContainsString('server-key', json_encode($metadata));

        $solution = '{"solution":"example"}';
        $captcha->expects(self::once())->method('verify')->with($solution, 'server-key')->willReturn($verdict);
        $form = $this->postedForm($metadata['name'], $solution);
        $form->expects($showError ? self::once() : self::never())->method('addError');
        $form->expects($markAsSpam ? self::once() : self::never())->method('markAsSpam');
        $captcha->validate($form);
    }

    public static function captchaEuVerdicts(): iterable
    {
        yield 'accepted' => [true, false, false];

        yield 'rejected' => [false, false, true];

        yield 'unavailable' => [null, true, false];
    }

    private function postedForm(string $name, string $value): Form
    {
        $form = $this->createMock(Form::class);
        $form->method('isGraphQLPosted')->willReturn(true);
        $form->method('getGraphQLArguments')->willReturn(['captcha' => ['name' => $name, 'value' => $value]]);

        return $form;
    }
}
