<?php

namespace Solspace\Freeform\Notifications;

use Solspace\Freeform\Events\Notifications\PrepareNotificationEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

interface NotificationInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see PrepareNotificationEvent} via {@see FreeformDispatcher}
     */
    public const PREPARE_NOTIFICATION = 'prepare-notification';

    public function getId(): ?int;

    public function getUid(): ?string;

    public function isEnabled(): bool;

    public function getClassName(): string;

    public function getName(): string;
}
