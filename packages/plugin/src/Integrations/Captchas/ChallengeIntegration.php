<?php

namespace Solspace\Freeform\Integrations\Captchas;

use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\DataObjects\SpamReason;
use Solspace\Freeform\Library\Integrations\BaseIntegration;
use Solspace\Freeform\Library\Integrations\EnabledByDefault\EnabledByDefaultTrait;
use Solspace\Freeform\Library\Integrations\Types\Captchas\CaptchaIntegrationInterface;
use Solspace\Freeform\Services\Headless\HeadlessPayloadHelper;

abstract class ChallengeIntegration extends BaseIntegration implements CaptchaIntegrationInterface
{
    use EnabledByDefaultTrait;
    protected const DEFAULT_ERROR = 'Please complete the spam protection check and try again.';

    private const DISPLAY_ERROR = 'display-error';
    private const SEND_TO_SPAM = 'send-to-spam';

    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\ButtonGroup(
        label: 'Failure Behavior',
        order: 30,
        options: [self::SEND_TO_SPAM => 'Send to Spam Folder', self::DISPLAY_ERROR => 'Display Error Message'],
    )]
    protected string $failureBehavior = self::DISPLAY_ERROR;

    #[VisibilityFilter('Boolean(enabled) && values.failureBehavior === "display-error"')]
    #[Input\Text(label: 'Error Message', order: 31, placeholder: self::DEFAULT_ERROR)]
    protected string $errorMessage = '';

    public function getErrorMessage(): string
    {
        return Freeform::t($this->errorMessage ?: static::DEFAULT_ERROR);
    }

    public function getFailureBehavior(): string
    {
        return $this->failureBehavior;
    }

    public function getScriptPaths(): array
    {
        return [];
    }

    abstract public function getPublicMetadata(): array;

    protected function isValidationOnly(Form $form): bool
    {
        return $form->isHeadlessPosted() && \in_array($form->getProperties()->get('headlessIntent'), ['validate', 'saveDraft'], true);
    }

    protected function getResponse(Form $form): ?string
    {
        $name = $this->getCaptchaHandle();
        if ($form->isHeadlessPosted()) {
            return HeadlessPayloadHelper::getCaptchaResponse($form, $name);
        }

        if ($form->isGraphQLPosted()) {
            return CaptchasBundle::getGraphQLResponse($form, $name);
        }

        $value = \Craft::$app->getRequest()->getBodyParam($name);

        return \is_string($value) && '' !== trim($value) ? $value : null;
    }

    protected function reject(Form $form, string $reason, bool $requireRetry = false): void
    {
        if ($requireRetry || self::SEND_TO_SPAM !== $this->getFailureBehavior()) {
            $form->addError($this->getErrorMessage());

            return;
        }

        $form->markAsSpam(SpamReason::TYPE_CAPTCHA, $this->getServiceProvider().' - '.$reason);
    }
}
