<?php

namespace Solspace\Freeform\Bundles\Persistence;

use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\FormTranslationRecord;
use Twig\Error\Error as TwigError;

final class RedirectSettingsPersistence
{
    public static function prepare(FormRecord $record, \stdClass $behavior, PersistFormEvent $event): void
    {
        $payload = $event->getPayload();
        $posted = $payload->form->settings->behavior ?? new \stdClass();
        $admin = PermissionHelper::isAdmin();

        self::prepareReturnUrl($record, $behavior, $posted, $admin, $event);

        $saveAdvanced = self::advancedPreference($record, $posted, SaveRedirectTwig::SETTING, $admin, $event);
        if ($saveAdvanced && !$record->getAttribute(SaveRedirectTwig::SETTING)
            && (!Freeform::getInstance()->isPro() || !Freeform::getInstance()->settings->getSettingsModel()->getAdvancedSaveRedirectTwigEnabled())) {
            self::error($event, SaveRedirectTwig::SETTING, 'Enable advanced Twig in Freeform’s Form Behavior settings first.');
        }
        $record->setAttribute(SaveRedirectTwig::SETTING, $saveAdvanced);
        self::validateSaveRedirects($record, $event, $saveAdvanced);
    }

    private static function prepareReturnUrl(FormRecord $record, \stdClass $behavior, \stdClass $posted, bool $admin, PersistFormEvent $event): void
    {
        $storedSource = $record->getStoredReturnUrl();
        $source = $posted->returnUrl ?? ($record->getIsNewRecord() ? ($behavior->returnUrl ?? '') : $storedSource);
        $allowed = (string) $record->getAttribute(ReturnUrlPolicy::ALLOWED_ORIGINS);
        $storedAdvanced = (bool) $record->getAttribute(ReturnUrlPolicy::ADVANCED_TWIG);
        $advanced = self::advancedPreference($record, $posted, ReturnUrlPolicy::ADVANCED_TWIG, $admin, $event);

        if (BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL !== ($behavior->successBehavior ?? null)) {
            $source = $record->getIsNewRecord() ? '' : $storedSource;
        }
        if (!\is_string($source)) {
            self::error($event, 'returnUrl', 'Enter a Return URL as text.');

            return;
        }

        if (BasicTwig::editorSource($source) === BasicTwig::editorSource($storedSource)) {
            $source = $storedSource;
        } elseif ($storedAdvanced && !NotificationTemplateTwig::canEditAdvancedSource()) {
            if (!NotificationTemplateTwig::canEditField($storedSource)) {
                self::error($event, 'returnUrl', 'Ask an administrator for access to edit this advanced Return URL.');

                return;
            }
            if ('' !== $source) {
                $source = BasicTwig::mark($source);
            }
        }

        $behavior->returnUrl = $source;
        $record->setAttribute(ReturnUrlPolicy::ADVANCED_TWIG, $advanced);
        if ((!$advanced || BasicTwig::isBasic($source)) && ($source !== $storedSource || $storedAdvanced !== $advanced)) {
            try {
                FormTemplateTwig::validate($source);
            } catch (TwigError) {
                self::error($event, 'returnUrl', 'Use standard Freeform Twig in the Return URL, or ask an administrator to enable advanced Twig.');
            }
        }

        $requested = $posted->{ReturnUrlPolicy::ALLOWED_ORIGINS} ?? $allowed;
        $origins = \is_string($requested) ? ReturnUrlPolicy::parseAllowedOrigins($requested) : null;
        if (null === $origins) {
            self::error($event, ReturnUrlPolicy::ALLOWED_ORIGINS, 'Enter one HTTP or HTTPS origin per line, without a path, query string, or fragment.');

            return;
        }

        $approval = implode("\n", $origins);
        if ($approval !== $allowed && !$admin) {
            self::error($event, ReturnUrlPolicy::ALLOWED_ORIGINS, 'Only administrators can change allowed Return URL origins.');

            return;
        }
        if ($source === $storedSource && $approval === $allowed) {
            return;
        }

        $analysis = ReturnUrlPolicy::analyze($source);
        if ($analysis['invalid']) {
            self::error($event, 'returnUrl', 'Enter a relative path or a valid HTTP or HTTPS Return URL.');
        } elseif ($analysis['dynamic'] && !$origins) {
            self::error($event, $admin ? ReturnUrlPolicy::ALLOWED_ORIGINS : 'returnUrl', 'Approve the possible website origins before saving a Return URL whose website address is determined by Twig.');
        } else {
            $record->setAttribute(ReturnUrlPolicy::ALLOWED_ORIGINS, '' !== $approval ? $approval : null);
            $record->setAttribute(ReturnUrlPolicy::LEGACY_SOURCE, null);
        }
    }

    private static function advancedPreference(FormRecord $record, \stdClass $posted, string $setting, bool $admin, PersistFormEvent $event): bool
    {
        $current = (bool) $record->getAttribute($setting);
        $requested = $posted->{$setting} ?? $current;
        if ($requested === $current) {
            return $current;
        }
        if (!$admin || !\is_bool($requested)) {
            self::error($event, $setting, 'Only administrators can change this advanced Twig setting.');

            return $current;
        }

        return $requested;
    }

    private static function validateSaveRedirects(FormRecord $record, PersistFormEvent $event, bool $advanced): void
    {
        $payload = $event->getPayload();
        $pages = $payload->layout->pages ?? [];
        $translations = (array) ($payload->translations ?? []);
        if (!$pages && !$translations) {
            return;
        }

        $savedPages = $savedTranslations = [];
        if (!$record->getIsNewRecord()) {
            foreach (FormPageRecord::findAll(['formId' => $record->id]) as $page) {
                $savedPages[$page->uid] = (string) (JsonHelper::decode($page->metadata)->buttons->saveRedirectUrl ?? '');
            }
            if ($translations) {
                foreach (FormTranslationRecord::findAll(['formId' => $record->id]) as $translation) {
                    $savedTranslations[$translation->siteId] = (array) (JsonHelper::decode($translation->translations)->pages ?? []);
                }
            }
        }

        $canEdit = NotificationTemplateTwig::canEditAdvancedSource();
        $canEnable = $canEdit && $advanced && Freeform::getInstance()->settings->getSettingsModel()->getAdvancedSaveRedirectTwigEnabled();
        $updatedPages = $savedPages;
        foreach ($pages as $page) {
            if (isset($page->buttons->saveRedirectUrl)) {
                $saved = $savedPages[$page->uid] ?? '';
                $page->buttons->saveRedirectUrl = self::preserveBasicSource($saved, $page->buttons->saveRedirectUrl);
                $updatedPages[$page->uid] = $page->buttons->saveRedirectUrl;
                self::checkSaveRedirect($page->uid, $saved, $page->buttons->saveRedirectUrl, $canEdit, $canEnable, $event);
            }
        }
        foreach ($translations as $siteId => $translation) {
            $saved = $savedTranslations[$siteId] ?? [];
            $incoming = (array) ($translation->pages ?? []);
            foreach (array_keys($saved + $incoming) as $uid) {
                if (!isset($saved[$uid]->saveRedirectUrl) && !isset($incoming[$uid]->saveRedirectUrl)) {
                    continue;
                }
                $previous = (string) ($saved[$uid]->saveRedirectUrl ?? $savedPages[$uid] ?? '');
                if (isset($incoming[$uid]->saveRedirectUrl)) {
                    $incoming[$uid]->saveRedirectUrl = self::preserveBasicSource($previous, $incoming[$uid]->saveRedirectUrl);
                }
                self::checkSaveRedirect(
                    $uid,
                    $previous,
                    $incoming[$uid]->saveRedirectUrl ?? $updatedPages[$uid] ?? '',
                    $canEdit,
                    $canEnable,
                    $event,
                );
            }
        }
    }

    private static function preserveBasicSource(string $saved, mixed $source): mixed
    {
        return \is_string($source) && BasicTwig::editorSource($source) === BasicTwig::editorSource($saved) ? $saved : $source;
    }

    private static function checkSaveRedirect(string $uid, string $saved, mixed $source, bool $canEdit, bool $canEnable, PersistFormEvent $event): void
    {
        if ($saved === $source) {
            return;
        }
        if (!\is_string($source)) {
            $message = 'Enter the Save & Continue redirect as text.';
        } elseif (!$canEdit && SaveRedirectTwig::requiresAdvancedTwig($saved) && !BasicTwig::isBasic($saved)) {
            $message = 'Ask an administrator for access to edit this advanced Save & Continue redirect.';
        } elseif (BasicTwig::isBasic($source)) {
            try {
                FormTemplateTwig::validate(SaveRedirectTwig::render($source, ['token' => '', 'key' => '', 'form.handle' => '']));

                return;
            } catch (TwigError) {
                $message = 'Use standard Freeform Twig in this Save & Continue redirect.';
            }
        } elseif (!$canEnable && SaveRedirectTwig::requiresAdvancedTwig($source)) {
            $message = 'Use the standard resume placeholders or ask an administrator to enable advanced Twig for Save & Continue redirects.';
        } else {
            return;
        }

        $event->addErrorsToResponse('pages', [$uid => ['saveRedirectUrl' => [Freeform::t($message)]]]);
    }

    private static function error(PersistFormEvent $event, string $field, string $message): void
    {
        $event->addErrorsToResponse('form', ['behavior' => [$field => [Freeform::t($message)]]]);
    }
}
