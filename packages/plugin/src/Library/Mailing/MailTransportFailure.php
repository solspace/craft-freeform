<?php

namespace Solspace\Freeform\Library\Mailing;

use craft\mail\Mailer;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use yii\log\Logger;

class MailTransportFailure
{
    /** @return array{mixed, ?TransportExceptionInterface} */
    public static function observe(callable $send): array
    {
        // Craft 5 logs transport exceptions before returning false from send().
        // Keep those messages in Yii's buffer until this send returns.
        $logger = \Yii::getLogger();
        $offset = \count($logger->messages);
        $flushInterval = $logger->flushInterval;
        $logger->flushInterval = 0;

        try {
            $sent = $send();
            $failure = !$sent ? self::findFailure(\array_slice($logger->messages, $offset)) : null;

            return [$sent, $failure];
        } finally {
            $logger->flushInterval = $flushInterval;
        }
    }

    private static function findFailure(array $messages): ?TransportExceptionInterface
    {
        $warning = null;
        $failure = null;
        foreach ($messages as [$message, $level, $category]) {
            if (Logger::LEVEL_WARNING === $level && Mailer::class.'::send' === $category && \is_string($message)) {
                $warning = $message;

                continue;
            }

            if (Logger::LEVEL_ERROR === $level && $message instanceof TransportExceptionInterface
                && $warning === 'Error sending email: '.$message->getMessage()) {
                $failure = $message;
            }
        }

        return $failure;
    }
}
