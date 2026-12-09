<?php

namespace Solspace\Freeform\Integrations\Captchas\Snaptcha;

use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Html;
use putyourlightson\snaptcha\models\SnaptchaModel;
use putyourlightson\snaptcha\Snaptcha as SnaptchaPlugin;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\Captchas\ChallengeIntegration;

#[Type(name: 'Snaptcha', type: Type::TYPE_CAPTCHAS, readme: __DIR__.'/README.md', iconPath: __DIR__.'/icon.svg')]
class Snaptcha extends ChallengeIntegration
{
    public const SCRIPT = 'js/scripts/front-end/captchas/snaptcha/refresh.js';
    public const RESPONSE_TOKENS = 'freeformSnaptcha';

    public static function isInstallable(): bool
    {
        return null !== self::getPlugin();
    }

    public function getPublicMetadata(): array
    {
        return ['provider' => 'snaptcha'];
    }

    public function getHtmlTag(Form $form): string
    {
        $value = self::getPlugin()?->snaptcha->getFieldValue(new SnaptchaModel());
        $name = $this->getCaptchaHandle();
        $tokens = $form->getProperties()->get(self::RESPONSE_TOKENS, []);
        $tokens[$name] = $value ?? '';
        $form->getProperties()->set(self::RESPONSE_TOKENS, $tokens);

        return Html::hiddenInput($name, $value ?? '', ['data-freeform-snaptcha' => true]);
    }

    public function getScriptPaths(): array
    {
        return [self::SCRIPT];
    }

    public function getCaptchaHandle(): string
    {
        return 'freeform-snaptcha-response-'.$this->getHandle();
    }

    public function validate(Form $form): void
    {
        if ($this->isValidationOnly($form)) {
            return;
        }

        $plugin = self::getPlugin();
        if (null === $plugin) {
            $this->logger->warning('The Snaptcha plugin is unavailable.', ['form' => $form->getHandle()]);
            $this->reject($form, 'Snaptcha is unavailable.', requireRetry: true);

            return;
        }

        if (!$plugin->snaptcha->validateField($this->getResponse($form))) {
            $this->reject($form, 'The token was rejected.');
        }
    }

    private static function getPlugin(): ?SnaptchaPlugin
    {
        $plugin = Plugins::getPlugin('snaptcha');

        return $plugin instanceof SnaptchaPlugin ? $plugin : null;
    }
}
