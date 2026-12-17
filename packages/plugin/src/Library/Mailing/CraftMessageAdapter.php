<?php

namespace Solspace\Freeform\Library\Mailing;

use CraftCms\Cms\Email\Mailables\CraftMailable;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * façade duck-typing `craft\mail\Message` APIs used by MailerService / FormMonitor /
 * digest / export / save-form / error notifications.
 *
 * Send path uses {@see CraftMailable} + {@see Mail::send}. Preview uses {@see getSymfonyEmail()}.
 * Not a full Message twin — headers/attachments/variables are stored and applied at build/send time.
 */
class CraftMessageAdapter
{
    /** @var null|array<string, mixed> Twig / notification template variables (Yii Message compatibility). */
    public ?array $variables = null;

    /** @var array<int|string, string> */
    private array $to = [];

    /** @var array<int|string, string> */
    private array $from = [];

    /** @var array<int|string, string> */
    private array $cc = [];

    /** @var array<int|string, string> */
    private array $bcc = [];

    /** @var array<int|string, string> */
    private array $replyTo = [];

    private ?string $subject = null;

    private ?\Throwable $sendFailure = null;

    private ?string $htmlBody = null;

    private ?string $textBody = null;

    /** @var array<string, mixed> */
    private array $headers = [];

    /** @var list<array{type: string, path?: string, content?: string, options: array}> */
    private array $attachments = [];

    public function setTo(mixed $to): static
    {
        $this->to = $this->normalizeAddresses($to);

        return $this;
    }

    public function getTo(): array
    {
        return $this->to;
    }

    public function setFrom(mixed $from): static
    {
        $this->from = $this->normalizeAddresses($from);

        return $this;
    }

    public function getFrom(): array
    {
        return $this->from;
    }

    public function setCc(mixed $cc): static
    {
        $this->cc = $this->normalizeAddresses($cc);

        return $this;
    }

    public function getCc(): array
    {
        return $this->cc;
    }

    public function setBcc(mixed $bcc): static
    {
        $this->bcc = $this->normalizeAddresses($bcc);

        return $this;
    }

    public function getBcc(): array
    {
        return $this->bcc;
    }

    public function setReplyTo(mixed $replyTo): static
    {
        $this->replyTo = $this->normalizeAddresses($replyTo);

        return $this;
    }

    public function getReplyTo(): array
    {
        return $this->replyTo;
    }

    public function setSubject(string $subject): static
    {
        $this->subject = $subject;

        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setHtmlBody(string $html): static
    {
        $this->htmlBody = $html;

        return $this;
    }

    public function setTextBody(string $text): static
    {
        $this->textBody = $text;

        return $this;
    }

    public function setHeader(string $name, mixed $value): static
    {
        $this->headers[$name] = $value;

        return $this;
    }

    /**
     * @param array<string, mixed> $headers
     */
    public function setHeaders(array $headers): static
    {
        foreach ($headers as $name => $value) {
            $this->setHeader((string) $name, $value);
        }

        return $this;
    }

    public function getHeader(string $name): mixed
    {
        return $this->headers[$name] ?? null;
    }

    /**
     * @param array{fileName?: string, contentType?: string} $options
     */
    public function attach(string $path, array $options = []): static
    {
        $this->attachments[] = ['type' => 'path', 'path' => $path, 'options' => $options];

        return $this;
    }

    /**
     * @param array{fileName?: string, contentType?: string} $options
     */
    public function attachContent(string $content, array $options = []): static
    {
        $this->attachments[] = ['type' => 'content', 'content' => $content, 'options' => $options];

        return $this;
    }

    /**
     * Send via CraftMailable + Mail::send.
     */
    public function send(): bool
    {
        $this->sendFailure = null;

        try {
            Mail::send($this->toMailable());

            return true;
        } catch (\Throwable $exception) {
            $this->sendFailure = $exception;

            return false;
        }
    }

    /**
     * Preview / tools path — Symfony Email without sending (Yii Message::getSymfonyEmail parity).
     */
    public function getSendFailure(): ?\Throwable
    {
        return $this->sendFailure;
    }

    public function getSymfonyEmail(): Email
    {
        $email = new Email();
        $this->applyToSymfonyEmail($email);

        return $email;
    }

    public function toMailable(): CraftMailable
    {
        $adapter = $this;

        return new class($adapter) extends CraftMailable {
            public function __construct(private CraftMessageAdapter $adapter) {}

            protected function buildView()
            {
                // A plain-text reply sets its body on the Symfony message.
                return parent::buildView() ?? [];
            }

            public function build(): static
            {
                $mailable = $this;
                $a = $this->adapter;

                if (null !== $a->getSubject()) {
                    $mailable = $mailable->subject($a->getSubject());
                }

                foreach ($a->getFrom() as $address => $name) {
                    $mailable = \is_int($address)
                        ? $mailable->from($name)
                        : $mailable->from($address, (string) $name);
                }

                foreach ($a->getTo() as $address => $name) {
                    $mailable = \is_int($address)
                        ? $mailable->to($name)
                        : $mailable->to($address, (string) $name);
                }

                foreach ($a->getCc() as $address => $name) {
                    $mailable = \is_int($address)
                        ? $mailable->cc($name)
                        : $mailable->cc($address, (string) $name);
                }

                foreach ($a->getBcc() as $address => $name) {
                    $mailable = \is_int($address)
                        ? $mailable->bcc($name)
                        : $mailable->bcc($address, (string) $name);
                }

                foreach ($a->getReplyTo() as $address => $name) {
                    $mailable = \is_int($address)
                        ? $mailable->replyTo($name)
                        : $mailable->replyTo($address, (string) $name);
                }

                $html = $a->htmlBodyValue();
                $text = $a->textBodyValue();
                if (null !== $html) {
                    $mailable = $mailable->html($html);
                }

                return $mailable->withSymfonyMessage(static function (Email $message) use ($a, $text): void {
                    if (null !== $text) {
                        $message->text($text);
                    }
                    $a->applyHeadersAndAttachments($message);
                });
            }
        };
    }

    /** @internal */
    public function htmlBodyValue(): ?string
    {
        return $this->htmlBody;
    }

    /** @internal */
    public function textBodyValue(): ?string
    {
        return $this->textBody;
    }

    /** @internal */
    public function applyHeadersAndAttachments(Email $email): void
    {
        foreach ($this->headers as $name => $value) {
            if (\is_array($value)) {
                $email->getHeaders()->addTextHeader($name, implode(', ', array_map('strval', $value)));
            } else {
                $email->getHeaders()->addTextHeader($name, (string) $value);
            }
        }

        foreach ($this->attachments as $attachment) {
            $fileName = $attachment['options']['fileName'] ?? null;
            $contentType = $attachment['options']['contentType'] ?? null;
            if ('path' === $attachment['type']) {
                $email->attachFromPath($attachment['path'], $fileName, $contentType);
            } else {
                $email->attach($attachment['content'], $fileName ?? 'attachment', $contentType);
            }
        }
    }

    private function applyToSymfonyEmail(Email $email): void
    {
        if (null !== $this->subject) {
            $email->subject($this->subject);
        }
        if (null !== $this->htmlBody) {
            $email->html($this->htmlBody);
        }
        if (null !== $this->textBody) {
            $email->text($this->textBody);
        }

        $this->applyAddressList($email, 'from', $this->from);
        $this->applyAddressList($email, 'to', $this->to);
        $this->applyAddressList($email, 'cc', $this->cc);
        $this->applyAddressList($email, 'bcc', $this->bcc);
        $this->applyAddressList($email, 'replyTo', $this->replyTo);
        $this->applyHeadersAndAttachments($email);
    }

    /**
     * @param array<int|string, string> $addresses
     */
    private function applyAddressList(Email $email, string $method, array $addresses): void
    {
        if (!$addresses) {
            return;
        }

        $list = [];
        foreach ($addresses as $address => $name) {
            if (\is_int($address)) {
                $list[] = new Address((string) $name);
            } else {
                $list[] = new Address((string) $address, (string) $name);
            }
        }

        $email->{$method}(...$list);
    }

    /**
     * @return array<int|string, string>
     */
    private function normalizeAddresses(mixed $addresses): array
    {
        if (null === $addresses || [] === $addresses || '' === $addresses) {
            return [];
        }

        if (\is_string($addresses)) {
            return [$addresses => ''];
        }

        if (!\is_array($addresses)) {
            return [];
        }

        $normalized = [];
        foreach ($addresses as $key => $value) {
            if (\is_int($key)) {
                $normalized[] = (string) $value;
            } else {
                $normalized[(string) $key] = (string) $value;
            }
        }

        return $normalized;
    }
}
