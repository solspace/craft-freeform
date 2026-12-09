<?php

namespace Solspace\Freeform\Bundles\Form\Context\Session\StorageTypes;

use Carbon\Carbon;
use Solspace\Freeform\Bundles\Form\Context\Session\Bag\SessionBag;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\GetCustomPropertyEvent;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\PrepareAjaxResponsePayloadEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\EncryptionHelper;
use Solspace\Freeform\Library\Helpers\RequestHelper;
use Solspace\Freeform\Library\Helpers\SecurityHelper;

class PayloadStorage
{
    public const INPUT_PREFIX = 'freeform_payload';
    public const PROPERTY_KEY = 'payload';

    private static array $encryptedPayloadCache = [];
    private static array $decryptedPayloadCache = [];

    private ?string $secret;

    public function __construct(?string $secret = null, ?FreeformDispatcher $dispatcher = null)
    {
        $this->secret = $secret;
        $dispatcher ??= app(FreeformDispatcher::class);

        $dispatcher->listen(GetCustomPropertyEvent::class, [$this, 'attachProperty']);
        $dispatcher->listen(RenderBeforeClosingTagEvent::class, [$this, 'attachInput']);
        $dispatcher->listen(OutputAsJsonEvent::class, [$this, 'attachJson']);
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(PrepareAjaxResponsePayloadEvent::class, [$this, 'attachToAjaxResponse'])
        ;
        $dispatcher->listen(BeforeHandleRequestEvent::class, [$this, 'requirePayload']);
    }

    public function attachProperty(GetCustomPropertyEvent $event): void
    {
        if ($event->getForm()->isPreview()) {
            return;
        }

        if (self::PROPERTY_KEY !== $event->getKey()) {
            return;
        }

        $event->setValue($this->getEncryptedBag($event->getForm()));
    }

    public function requirePayload(HandleRequestEvent $event): void
    {
        $form = $event->getForm();

        if ($form->isGraphQLPosted() || $form->isHeadlessPosted()) {
            return;
        }

        if (app()->runningInConsole()) {
            return;
        }

        $payload = $this->getPostedPayload();
        $bag = $this->getDecryptedBag($form, $payload);

        if (!$bag) {
            $form->addError('Payload missing');
            $event->isValid = false;
        }
    }

    public function attachInput(RenderTagEvent $event): void
    {
        $form = $event->getForm();
        if ($form->isPreview()) {
            return;
        }

        $payload = $this->getEncryptedBag($form);

        $name = self::INPUT_PREFIX;

        $event->addChunk('<input type="hidden" name="'.$name.'" value="'.$payload.'" />');
    }

    public function attachJson(OutputAsJsonEvent $event): void
    {
        $form = $event->getForm();
        if ($form->isPreview()) {
            return;
        }

        $payload = $this->getEncryptedBag($form);

        $name = self::INPUT_PREFIX;

        $event->add($name, $payload);
    }

    public function attachToAjaxResponse(PrepareAjaxResponsePayloadEvent $event): void
    {
        $form = $event->getForm();
        $payload = $this->getEncryptedBag($form);

        $name = self::INPUT_PREFIX;

        $event->add($name, $payload);
    }

    public function getBag(Form $form): ?SessionBag
    {
        $payload = $this->getPostedPayload();

        return $this->getDecryptedBag($form, $payload);
    }

    private function getPostedPayload(): ?string
    {
        $payload = RequestHelper::post(self::INPUT_PREFIX);

        return $payload ? htmlspecialchars($payload, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML401) : null;
    }

    private function getDecryptedBag(Form $form, ?string $payload = null)
    {
        if (null === $payload) {
            return null;
        }

        $key = $this->getKey($form);
        $cacheKey = hash('sha256', $key.'|'.$payload);
        if (!\array_key_exists($cacheKey, self::$decryptedPayloadCache)) {
            if (false === base64_decode($payload, true)) {
                return null;
            }
            $decoded = EncryptionHelper::decryptByKey($key, $payload);
            if ('' === $decoded) {
                return null;
            }
            $json = json_decode($decoded, true);

            if (!\is_array($json) || !isset($json['utime'], $json['properties'], $json['attributes']) || !\is_array($json['properties']) || !\is_array($json['attributes'])) {
                return null;
            }

            $lastUpdate = Carbon::createFromTimestampUTC($json['utime']);
            $properties = $json['properties'];
            $attributes = $json['attributes'];

            $bag = new SessionBag($form->getId(), $properties, $attributes, $lastUpdate);

            self::$decryptedPayloadCache[$cacheKey] = $bag;
        }

        return self::$decryptedPayloadCache[$cacheKey];
    }

    private function getEncryptedBag(Form $form): string
    {
        $cacheKey = hash('sha256', $this->getKey($form).'|'.$form->getHash());
        if (!\array_key_exists($cacheKey, self::$encryptedPayloadCache)) {
            $key = $this->getKey($form);

            $payload = json_encode([
                'utime' => (new Carbon('now', 'UTC'))->timestamp,
                'properties' => $form->getProperties(),
                'attributes' => $form->getAttributes(),
            ]);

            $encryptedPayload = EncryptionHelper::encryptByKey($key, $payload);

            self::$encryptedPayloadCache[$cacheKey] = $encryptedPayload;
        }

        return self::$encryptedPayloadCache[$cacheKey];
    }

    private function getKey(Form $form): string
    {
        $key = $this->secret ?: SecurityHelper::getSecurityKey();
        $key .= $form->getUid();

        return $key;
    }
}
