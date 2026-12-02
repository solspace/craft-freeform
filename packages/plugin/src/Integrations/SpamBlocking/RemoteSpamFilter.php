<?php

namespace Solspace\Freeform\Integrations\SpamBlocking;

use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Validators\Required;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Interfaces\EncryptionInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\DataObjects\SpamReason;
use Solspace\Freeform\Library\Integrations\EnabledByDefault\EnabledByDefaultTrait;
use Solspace\Freeform\Library\Integrations\Types\SpamBlocking\SpamBlockingIntegration;

abstract class RemoteSpamFilter extends SpamBlockingIntegration
{
    use EnabledByDefaultTrait;

    #[Required]
    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_ENCRYPTED)]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Input\Text(label: 'API Key', order: 10)]
    protected ?string $apiKey = null;

    final public function validate(Form $form, bool $displayErrors): void
    {
        $request = \Craft::$app->getRequest();
        $apiKey = trim((string) $this->getProcessedValue($this->apiKey));

        try {
            $isSpam = '' === $apiKey ? null : $this->check(
                $form,
                $apiKey,
                $this->getSubmissionSignals($form) + [
                    'ip' => $request->getUserIP(),
                    'userAgent' => $request->getUserAgent(),
                    'referrer' => $request->getReferrer(),
                ],
            );
        } catch (GuzzleException|\JsonException|\UnexpectedValueException) {
            $isSpam = null;
        }

        if (null === $isSpam) {
            $this->logger->warning($this->getServiceProvider().' did not return a spam verdict.', ['form' => $form->getHandle()]);

            return;
        }

        if ($isSpam) {
            $form->markAsSpam(SpamReason::TYPE_GENERIC, $this->getServiceProvider().' flagged this submission as spam.');
            if ($displayErrors) {
                $form->addError(Freeform::t('Your submission has been blocked'));
            }
        }
    }

    abstract protected function check(Form $form, string $apiKey, array $signals): ?bool;

    protected function post(string $url, array $options): ResponseInterface
    {
        $response = \Craft::createGuzzleClient()->request('POST', $url, $options + [
            'allow_redirects' => false,
            'connect_timeout' => 2,
            'timeout' => 5,
        ]);
        if (200 !== $response->getStatusCode()) {
            throw new \UnexpectedValueException('Spam screening provider returned an unexpected HTTP status.');
        }

        return $response;
    }

    private function getSubmissionSignals(Form $form): array
    {
        $email = null;
        $content = [];
        foreach ($form->getLayout()->getFields() as $field) {
            if ($field instanceof EncryptionInterface && $field->isEncrypted()) {
                continue;
            }

            $type = $field->getType();
            if (!\in_array($type, [FieldInterface::TYPE_EMAIL, FieldInterface::TYPE_TEXT, FieldInterface::TYPE_TEXTAREA], true)) {
                continue;
            }

            $value = trim($field->getValueAsString());
            if (FieldInterface::TYPE_EMAIL === $type) {
                if (null === $email && filter_var($value, \FILTER_VALIDATE_EMAIL)) {
                    $email = $value;
                }
            } elseif ('' !== $value) {
                $content[] = $value;
            }
        }

        return ['email' => $email, 'content' => implode("\n", $content)];
    }
}
