<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Library\Database;

use Solspace\Freeform\Events\Forms\AfterDeleteEvent;
use Solspace\Freeform\Events\Forms\AfterSavePersistFormEvent;
use Solspace\Freeform\Events\Forms\BeforeDeleteEvent;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Twig\Markup;

interface FormHandlerInterface
{
    /**
     * @deprecated 6.0.0 Form saves dispatch {@see PersistFormEvent} phases via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_SAVE = 'beforeSave';

    /**
     * @deprecated 6.0.0 Form saves dispatch {@see AfterSavePersistFormEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_SAVE = 'afterSave';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeDeleteEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_DELETE = 'beforeDelete';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterDeleteEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_DELETE = 'afterDelete';

    public function renderFormTemplate(Form $form, string $templateName): ?Markup;

    public function renderSuccessTemplate(Form $form);

    /**
     * Increments the spam block counter by 1.
     *
     * @return int - new spam block count
     */
    public function incrementSpamBlockCount(Form $form): int;

    public function isSpamBehaviorSimulateSuccess(): bool;

    public function isSpamBehaviorReloadForm(): bool;

    public function isSpamFolderEnabled(): bool;

    public function isAjaxEnabledByDefault(): bool;

    public function shouldScrollToAnchor(Form $form): bool;

    public function isAutoscrollToErrorsEnabled(): bool;

    public function getDefaultFormattingTemplate(): string;
}
