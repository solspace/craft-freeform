<?php

namespace Solspace\Freeform\Attributes\Property\Implementations\Notifications\Recipients;

use Solspace\Freeform\Attributes\Property\TransformerInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Notifications\Components\Recipients\Recipient;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;

class RecipientTransformer implements TransformerInterface
{
    public function transform($value, ?Form $form = null): RecipientCollection
    {
        $collection = new RecipientCollection();

        if (!\is_array($value)) {
            return $collection;
        }

        foreach ($value as $recipient) {
            $email = \is_string($recipient['email'] ?? null) ? $recipient['email'] : '';
            $name = \is_string($recipient['name'] ?? null) ? $recipient['name'] : '';

            // Preserve the row for repair. An empty address is ignored by delivery.
            $collection->add(new Recipient($email, $name, isTemplate: true));
        }

        return $collection;
    }

    public function reverseTransform($value): array
    {
        $recipients = [];

        if ($value instanceof RecipientCollection) {
            foreach ($value->all() as $recipient) {
                $recipients[] = [
                    'email' => $recipient->getEmail(),
                    'name' => $recipient->getName(),
                ];
            }
        }

        return $recipients;
    }
}
