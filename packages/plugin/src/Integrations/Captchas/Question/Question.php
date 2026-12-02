<?php

namespace Solspace\Freeform\Integrations\Captchas\Question;

use craft\helpers\Html;
use craft\services\Security;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Captchas\CaptchasBundle;
use Solspace\Freeform\Integrations\Captchas\ChallengeIntegration;

#[Edition(Edition::LITE)]
#[Edition(Edition::PRO)]
#[Type(name: 'Question', type: Type::TYPE_CAPTCHAS, readme: __DIR__.'/README.md', iconPath: __DIR__.'/icon.svg')]
class Question extends ChallengeIntegration
{
    protected const DEFAULT_ERROR = 'Please check your answer to the spam protection question and try again.';

    #[Flag(self::FLAG_ENCRYPTED)]
    #[Input\TabularData(
        label: 'Security Questions',
        instructions: 'Freeform shows one question at random. Separate accepted answers with commas.',
        order: 10,
        value: [],
        configuration: [
            ['key' => 'question', 'label' => 'Question'],
            ['key' => 'answers', 'label' => 'Accepted answers'],
        ],
        sampleRows: [
            ['How many days are in a week?', '7, seven, sieben, sept, sette, zeven'],
            ['How many months are in a year?', '12, twelve, zwölf, douze, dodici, twaalf'],
            ['How many sides does a triangle have?', '3, three, drei, trois, tre, drie'],
            ['What is 2 plus 3?', '5, five, fünf, cinq, cinque, vijf'],
            ['How many minutes are in an hour?', '60, sixty, sechzig, soixante, sessanta, zestig'],
        ],
        sampleLabel: 'Sample questions',
    )]
    private array $questions = [];

    private ?array $publicMetadata = null;

    public function onBeforeSave(): void
    {
        if ($this->isEnabled() && !$this->getQuestions()) {
            throw new \InvalidArgumentException(Freeform::t('Add a security question and at least one accepted answer.'));
        }
    }

    public function getPublicMetadata(): array
    {
        if (null !== $this->publicMetadata) {
            return $this->publicMetadata;
        }

        $questions = $this->getQuestions();
        if (!$questions) {
            return $this->publicMetadata = ['provider' => 'question'];
        }

        $index = random_int(0, \count($questions) - 1);
        $question = $questions[$index]['question'];

        return $this->publicMetadata = [
            'provider' => 'question',
            'question' => Freeform::t($question),
            'challenge' => $this->getSecurity()->hashData($this->getChallengeData($index, $question)),
        ];
    }

    public function getHtmlTag(Form $form): string
    {
        $attributes = CaptchasBundle::getCaptchaAttributes($form);
        $attributes->replace('data-captcha', 'question');

        $metadata = $this->getPublicMetadata();
        if (!isset($metadata['challenge'])) {
            return '';
        }

        $id = $form->getUniqueId().'-'.$this->getCaptchaHandle();
        $label = Html::label(Html::encode($metadata['question']), $id);
        $input = Html::textInput($this->getCaptchaHandle(), '', ['id' => $id, 'autocomplete' => 'off', 'aria-required' => 'true']);
        $input .= Html::hiddenInput($this->getCaptchaHandle().'-challenge', $metadata['challenge']);

        return '<div'.$attributes.'>'.$label.' '.$input.'</div>';
    }

    public function getCaptchaHandle(): string
    {
        return 'freeform-captcha-answer-'.$this->getHandle();
    }

    public function validate(Form $form): void
    {
        if ($this->isValidationOnly($form)) {
            return;
        }

        $answer = $this->getResponse($form);
        if ($form->isHeadlessPosted() || $form->isGraphQLPosted()) {
            $payload = json_decode($answer ?? '', true);
            $answer = $payload['answer'] ?? null;
            $challenge = $payload['challenge'] ?? null;
        } else {
            $challenge = \Craft::$app->getRequest()->getBodyParam($this->getCaptchaHandle().'-challenge');
        }

        $answers = $this->getChallengeAnswers($challenge, $this->getQuestions());
        if (!\is_string($answer) || !\in_array(mb_strtolower(trim($answer)), $answers, true)) {
            $this->reject($form, 'Incorrect or missing answer.');
        }
    }

    protected function getSecurity(): Security
    {
        return \Craft::$app->getSecurity();
    }

    private function getChallengeAnswers(mixed $challenge, array $questions): array
    {
        if (!\is_string($challenge) || \strlen($challenge) > 320) {
            return [];
        }

        $data = $this->getSecurity()->validateData($challenge);
        if (false === $data) {
            return [];
        }

        $index = (int) strtok($data, ':');
        $question = $questions[$index] ?? null;
        if (!$question || $data !== $this->getChallengeData($index, $question['question'])) {
            return [];
        }

        return $question['answers'];
    }

    private function getChallengeData(int $index, string $question): string
    {
        return $index.':question:'.hash('sha256', $this->getCaptchaHandle()."\0".$question);
    }

    private function getQuestions(): array
    {
        $questions = [];
        foreach ($this->questions as $row) {
            $row = (array) $row;
            $question = $row[0] ?? null;
            $answers = $row[1] ?? null;
            if (!\is_string($question) || '' === trim($question) || !\is_string($answers)) {
                continue;
            }

            $answers = $this->normalizeAnswers($answers);
            if ($answers) {
                $questions[] = ['question' => trim($question), 'answers' => $answers];
            }
        }

        return $questions;
    }

    private function normalizeAnswers(string $value): array
    {
        return array_values(array_filter(
            array_map(static fn (string $answer) => mb_strtolower(trim($answer)), explode(',', $value)),
            static fn (string $answer) => '' !== $answer,
        ));
    }
}
