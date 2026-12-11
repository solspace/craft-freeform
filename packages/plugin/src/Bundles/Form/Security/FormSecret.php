<?php

namespace Solspace\Freeform\Bundles\Form\Security;

use craft\web\Request;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use yii\base\Event;

class FormSecret extends FeatureBundle
{
    public const KEY = 'secret';
    private const HEADLESS_UPLOAD_SECRETS = 'headlessUploadSecrets';

    public function __construct()
    {
        Event::on(Form::class, Form::EVENT_FORM_LOADED, [$this, 'addSecret']);
    }

    public static function get(Form $form)
    {
        return $form->getProperties()->get(self::KEY);
    }

    public static function getUploadSecrets(Form $form): array
    {
        $secrets = $form->getProperties()->get(self::HEADLESS_UPLOAD_SECRETS, []);
        $secret = self::get($form);
        if (\is_string($secret) && '' !== $secret) {
            $secrets[] = $secret;
        }

        return $secrets;
    }

    public static function getHeadlessUploadToken(Request $request, mixed $bodyToken): ?string
    {
        $token = $request->getHeaders()->get('X-Freeform-Upload-Token') ?: $bodyToken;

        return \is_string($token) && '' !== trim($token) ? trim($token) : null;
    }

    public static function issueHeadlessUploadToken(Form $form): string
    {
        $nonce = CryptoHelper::getUniqueToken(32);

        return $nonce.'.'.self::signHeadlessUploadNonce($form, $nonce);
    }

    public static function getHeadlessUploadSecret(Form $form, ?string $token): ?string
    {
        if (null === $token || !preg_match('/\A([a-zA-Z0-9]{32})\.([a-f0-9]{64})\z/', $token, $parts)) {
            return null;
        }

        [, $nonce, $signature] = $parts;

        return hash_equals(self::signHeadlessUploadNonce($form, $nonce), $signature) ? hash('sha256', $token) : null;
    }

    public static function addHeadlessUploadToken(Form $form, ?string $token): void
    {
        $secret = self::getHeadlessUploadSecret($form, $token);
        if (null === $secret) {
            return;
        }

        $properties = $form->getProperties();
        $secrets = $properties->get(self::HEADLESS_UPLOAD_SECRETS, []);
        if (!\in_array($secret, $secrets, true)) {
            $properties->set(self::HEADLESS_UPLOAD_SECRETS, [...$secrets, $secret]);
        }
    }

    public function addSecret(FormEventInterface $event): void
    {
        $secret = CryptoHelper::getUniqueToken(20);
        $event->getForm()->getProperties()->set(self::KEY, $secret);
    }

    private static function signHeadlessUploadNonce(Form $form, string $nonce): string
    {
        $key = \Craft::$app->getConfig()->getGeneral()->securityKey;

        return hash_hmac('sha256', 'freeform-upload:'.$form->getUid().':'.$nonce, $key);
    }
}
