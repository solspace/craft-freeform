<?php

namespace Solspace\Freeform\Integrations\Captchas\CaptchaEu;

use CraftCms\Cms\Support\Html;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Validators\Required;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\Captchas\CaptchasBundle;
use Solspace\Freeform\Integrations\Captchas\ChallengeIntegration;

#[Edition(Edition::LITE)]
#[Edition(Edition::PRO)]
#[Type(name: 'Captcha.eu', type: Type::TYPE_CAPTCHAS, readme: __DIR__.'/README.md', iconPath: __DIR__.'/icon.svg')]
class CaptchaEu extends ChallengeIntegration
{
    public const SCRIPT = 'js/scripts/front-end/captchas/captcha-eu/solution.js';
    private const DEFAULT_ENDPOINT = 'https://www.captcha.eu';

    #[Required]
    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Input\Text(label: 'Public Key', order: 10)]
    private ?string $publicKey = null;

    #[Required]
    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_ENCRYPTED)]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Input\Text(label: 'REST Key', order: 11)]
    private ?string $restKey = null;

    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Input\Text(label: 'Endpoint', instructions: 'Use the default unless Captcha.eu provides a different HTTPS endpoint.', order: 12)]
    private string $endpoint = self::DEFAULT_ENDPOINT;

    public function getPublicMetadata(): array
    {
        return ['provider' => 'captcha-eu', 'siteKey' => $this->getPublicKey(), 'apiEndpoint' => $this->getEndpoint()];
    }

    public function getHtmlTag(Form $form): string
    {
        $attributes = CaptchasBundle::getCaptchaAttributes($form);
        $attributes
            ->replace('data-captcha', 'captcha-eu')
            ->replace('data-sitekey', $this->getPublicKey())
            ->replace('data-endpoint', $this->getEndpoint() ?? '')
        ;

        return '<div'.$attributes.'>'.Html::hiddenInput($this->getCaptchaHandle()).'</div>';
    }

    public function getScriptPaths(): array
    {
        return [self::SCRIPT];
    }

    public function getCaptchaHandle(): string
    {
        return 'captcha-eu-response-'.$this->getHandle();
    }

    public function validate(Form $form): void
    {
        if ($this->isValidationOnly($form)) {
            return;
        }

        $solution = $this->getResponse($form);
        if (null === $solution || !\is_object(json_decode($solution))) {
            $this->reject($form, 'Missing or invalid solution.', requireRetry: true);

            return;
        }

        $restKey = trim((string) $this->getProcessedValue($this->restKey));

        try {
            $verdict = '' === $restKey ? null : $this->verify($solution, $restKey);
        } catch (GuzzleException|\JsonException) {
            $verdict = null;
        }

        if (null === $verdict) {
            $this->logger->warning('Captcha.eu verification is unavailable.', ['form' => $form->getHandle()]);
            $this->reject($form, 'Verification unavailable.', requireRetry: true);
        } elseif (!$verdict) {
            $this->reject($form, 'The solution was rejected.');
        }
    }

    protected function verify(string $solution, string $restKey): ?bool
    {
        $endpoint = $this->getEndpoint();
        if (null === $endpoint) {
            return null;
        }

        $response = (new Client())->request('POST', $endpoint.'/validate', [
            'headers' => ['Content-Type' => 'application/json', 'Rest-Key' => $restKey],
            'body' => $solution,
            'allow_redirects' => false,
            'connect_timeout' => 2,
            'timeout' => 5,
        ]);
        if (200 !== $response->getStatusCode()) {
            return null;
        }

        $data = json_decode((string) $response->getBody(), true, flags: \JSON_THROW_ON_ERROR);
        $success = $data['success'] ?? null;

        return \is_bool($success) ? $success : null;
    }

    private function getPublicKey(): string
    {
        return trim((string) $this->getProcessedValue($this->publicKey));
    }

    private function getEndpoint(): ?string
    {
        $endpoint = rtrim(trim((string) $this->getProcessedValue($this->endpoint)), '/') ?: self::DEFAULT_ENDPOINT;
        $parts = parse_url($endpoint);
        if (!filter_var($endpoint, \FILTER_VALIDATE_URL) || 'https' !== ($parts['scheme'] ?? null)
            || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        return $endpoint;
    }
}
