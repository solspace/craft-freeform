<?php

namespace Solspace\Freeform\Bundles\Form\Security;

use CraftCms\Cms\Support\Query;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\BeforeValidateEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class IdempotencyKeyBundle extends FeatureBundle
{
    private const KEY = 'idempotencyKey';
    private const TTL_MINUTES = 1;

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AttachFormAttributesEvent::class, [$this, 'attachIdempotencyKeyAttribute'])
        ;

        $dispatcher ??= app(FreeformDispatcher::class);
        $dispatcher->listen(BeforeValidateEvent::class, [$this, 'validateIdempotency']);
        $dispatcher->listen(SubmitEvent::class, [$this, 'storeIdempotencyKey']);
    }

    public function attachIdempotencyKeyAttribute(AttachFormAttributesEvent $event): void
    {
        if ($this->isIdempotencyDisabled()) {
            return;
        }

        $form = $event->getForm();
        $attributes = $form->getAttributes();

        $attributes->replace('data-idempotency', true);
    }

    public function validateIdempotency(ValidationEvent $event): void
    {
        if ($this->isIdempotencyDisabled()) {
            return;
        }

        $idempotencyKey = $this->getPostedKey();
        // Do nothing if no idempotency key exists
        if (null === $idempotencyKey) {
            return;
        }

        try {
            $ttl = self::TTL_MINUTES;
            $cutoff = Query::prepareDateForDb(new \DateTime("-{$ttl} minute"));
            $exists = DB::table(Submission::TABLE_STD)
                ->where(self::KEY, $idempotencyKey)
                ->where('formId', $event->getForm()->getId())
                ->where('dateCreated', '>=', $cutoff)
                ->limit(1)
                ->exists()
            ;
        } catch (\Throwable $e) {
            return;
        }

        if (!$exists) {
            return;
        }

        $event->getForm()->addError('This form has already been submitted.');
    }

    public function storeIdempotencyKey(SubmitEvent $event): void
    {
        if ($this->isIdempotencyDisabled()) {
            return;
        }

        $submission = $event->getSubmission();
        // Do nothing if an idempotency key is already set
        if ($submission->idempotencyKey) {
            return;
        }

        $idempotencyKey = $this->getPostedKey();
        if (null === $idempotencyKey) {
            return;
        }

        $submission->idempotencyKey = $idempotencyKey;
    }

    public function getPostedKey(): ?string
    {
        return request()->post(self::KEY);
    }

    public function isIdempotencyDisabled(): bool
    {
        return !$this->plugin()->settings->isUseIdempotencyKey();
    }
}
