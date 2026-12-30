<?php

namespace Solspace\Freeform\Bundles\Persistence;

use craft\web\Request;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Fields\Implementations\HtmlField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Fields\MollieField;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\Form\FormNotificationRecord;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\FormTranslationRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use yii\web\ForbiddenHttpException;

final class FormTwigEditing
{
    public static function requireAccess(FormRecord $form, \stdClass $payload): void
    {
        $event = new PersistFormEvent($payload, $form->id);
        self::validate($form, $event);
        if ($event->hasErrors()) {
            throw new ForbiddenHttpException(Freeform::t(AdvancedTwig::EDIT_DENIED));
        }
    }

    public static function validate(FormRecord $form, PersistFormEvent $event, bool $prepareBasic = false): void
    {
        $payload = $event->getPayload();
        $scopes = (int) $form->getAttribute(FormTwigScope::COLUMN);
        $hasReturnUrl = $form->allowAdvancedReturnUrlTwig && isset($payload->form);
        $hasFields = !empty($payload->layout->fields) || !empty((array) ($payload->translations ?? []));
        $hasRedirects = $form->allowAdvancedSaveRedirectTwig && (isset($payload->layout->pages) || isset($payload->translations));
        $hasRecipients = FormTwigScope::ManualRecipients->isEnabled($scopes) && !empty($payload->notifications);
        $advancedMappings = FormTwigScope::IntegrationMappings->isEnabled($scopes);
        $requestedMappings = $payload->form->settings->general->{FormTwigScope::IntegrationMappings->setting()} ?? null;
        if ($prepareBasic && \is_bool($requestedMappings) && $requestedMappings !== $advancedMappings) {
            $request = \Craft::$app->getRequest();
            if ($request instanceof Request && AdvancedTwig::canChange($request)) {
                $advancedMappings = $requestedMappings;
            }
        }
        $integrations = array_filter(
            (array) ($payload->integrations ?? []),
            static function ($integration) use ($advancedMappings, $prepareBasic): bool {
                $values = (array) ($integration->values ?? []);

                return $advancedMappings || \array_key_exists('message', $values)
                    || ($prepareBasic && [] !== self::mappingSources($values));
            },
        );
        if (!($hasReturnUrl || $hasFields || $hasRedirects || $hasRecipients || $integrations)) {
            return;
        }
        $canEditAdvanced = AdvancedTwig::canEditSource();
        if ($canEditAdvanced && !$prepareBasic) {
            return;
        }

        $message = [Freeform::t(AdvancedTwig::EDIT_DENIED)];
        $behavior = $payload->form->settings->behavior ?? null;
        if ($hasReturnUrl) {
            $saved = $form->getStoredReturnUrl();
            if ($prepareBasic && $behavior && \is_string($behavior->returnUrl ?? null)) {
                try {
                    $behavior->returnUrl = BasicTwig::prepare($saved, $behavior->returnUrl, $canEditAdvanced);
                } catch (\DomainException $exception) {
                    $event->addErrorsToResponse('form', ['behavior' => ['returnUrl' => [Freeform::t($exception->getMessage())]]]);
                }
            } elseif (!$canEditAdvanced && AdvancedTwig::sourceChanged($saved, $behavior->returnUrl ?? '')) {
                $event->addErrorsToResponse('form', ['behavior' => ['returnUrl' => $message]]);
            }
        }

        if ($hasFields) {
            self::validateFields($form, $payload, $scopes, $event, $message, $prepareBasic, $canEditAdvanced);
        }
        if ($hasRedirects) {
            self::validateRedirects($form, $payload, $event, $message, $prepareBasic, $canEditAdvanced);
        }
        if ($hasRecipients) {
            $saved = FormNotificationRecord::find()->where(['formId' => $form->id])->indexBy('uid')->all();
            foreach ($payload->notifications as $notification) {
                $current = self::metadata($saved[$notification->uid]->metadata ?? null);
                foreach (['recipients', 'recipientMapping'] as $property) {
                    if ($prepareBasic) {
                        try {
                            $notification->{$property} = BasicTwig::prepareTree($current[$property] ?? [], $notification->{$property} ?? [], $canEditAdvanced);
                        } catch (\DomainException $exception) {
                            $event->addErrorsToResponse('notifications', [$notification->uid => [$property => [Freeform::t($exception->getMessage())]]]);
                        }
                    } elseif (self::twigChanged($current[$property] ?? [], $notification->{$property} ?? [])) {
                        $event->addErrorsToResponse('notifications', [$notification->uid => [$property => $message]]);
                    }
                }
            }
        }
        if ($integrations) {
            self::validateIntegrations($form, $integrations, $advancedMappings, $event, $message, $prepareBasic, $canEditAdvanced);
        }
    }

    /** Custom mapping values are the only mappings that compile Twig. */
    public static function mappingSources(array $metadata): array
    {
        $sources = [];
        foreach ($metadata as $property => $rows) {
            foreach ((array) $rows as $name => $row) {
                $row = (array) $row;
                $source = $row['value'] ?? null;
                if (FieldMapItem::TYPE_CUSTOM === ($row['type'] ?? null) && \is_string($source) && AdvancedTwig::containsTwig($source)) {
                    $sources[$property][$name] = $source;
                }
            }
        }

        return $sources;
    }

    public static function hasAdvancedSources(FormRecord $form): bool
    {
        return $form->allowAdvancedReturnUrlTwig || $form->allowAdvancedSaveRedirectTwig || (int) $form->getAttribute(FormTwigScope::COLUMN)
            || FormFieldRecord::find()->where(['formId' => $form->id])->andWhere(['or', [UploadLocationTwig::SETTING => true], [PaymentFieldTwig::SETTING => true]])->exists();
    }

    public static function getFieldLocks(Form $form): array
    {
        $attributes = $form->allowsLegacyTwig(FormTwigScope::FieldAttributes);
        $html = $form->allowsLegacyTwig(FormTwigScope::HtmlBlocks);
        if ((!$attributes && !$html) || AdvancedTwig::canEditSource()) {
            return [];
        }

        $translations = self::storedTranslations($form->getId());
        $locks = [];
        foreach (FormFieldRecord::find()->where(['formId' => $form->getId()])->all() as $record) {
            $saved = self::metadata($record->metadata);
            $htmlEnabled = $html && is_a($record->type, HtmlField::class, true) && !empty($saved['twig']);
            $base = self::fieldVariantLocks($saved, $attributes, $htmlEnabled);
            $variants = [];
            $twig = $base['content'] ?? false;
            foreach ($translations as $site => $translation) {
                $properties = $translation['fields'][$record->uid] ?? [];
                $variant = self::fieldVariantLocks($properties, $attributes, $htmlEnabled);
                if ($variant) {
                    $variants[$site] = $variant;
                    $twig = $twig || ($variant['content'] ?? false);
                }
            }

            if ($base || $variants) {
                $locks[$record->uid] = $base + ['translations' => $variants, 'twig' => $twig];
            }
        }

        return $locks;
    }

    public static function getMappingLocks(Form $form, array $integrations): array
    {
        if (!$form->allowsLegacyTwig(FormTwigScope::IntegrationMappings) || AdvancedTwig::canEditSource()) {
            return [];
        }

        $locks = [];
        foreach ($integrations as $integration) {
            $values = array_column($integration['properties'], 'value', 'handle');
            foreach (self::mappingSources($values) as $handle => $rows) {
                foreach ($rows as $key => $source) {
                    if (BasicTwig::isProtected($source)) {
                        $locks[$integration['id']][$handle][] = (string) $key;
                    }
                }
            }
        }

        return $locks;
    }

    public static function prepareMappingValues(array $stored, array &$values, bool $canEditAdvanced): array
    {
        $errors = [];
        $storedSources = self::mappingSources($stored);
        $postedSources = self::mappingSources($values);
        foreach (array_unique(array_merge(array_keys($storedSources), array_keys($postedSources))) as $handle) {
            if (!\array_key_exists($handle, $values)) {
                continue;
            }

            $storedRows = $storedSources[$handle] ?? [];
            $postedRows = $postedSources[$handle] ?? [];
            foreach (array_keys($storedRows + $postedRows) as $key) {
                try {
                    $source = BasicTwig::prepareTree($storedRows[$key] ?? null, $postedRows[$key] ?? null, $canEditAdvanced);
                    if (!\array_key_exists($key, $postedRows)) {
                        continue;
                    }

                    $row = ((array) $values[$handle])[$key];
                    if (\is_array($row)) {
                        $row['value'] = $source;
                        if (\is_array($values[$handle])) {
                            $values[$handle][$key] = $row;
                        } else {
                            $values[$handle]->{$key} = $row;
                        }
                    } else {
                        $row->value = $source;
                    }
                } catch (\DomainException $exception) {
                    $errors[$handle.'.'.$key] = Freeform::t($exception->getMessage());
                }
            }
        }

        return $errors;
    }

    /** @return array<string, list<string>> */
    public static function validateRestrictedMappingValues(array $values): array
    {
        $errors = [];
        foreach (self::mappingSources($values) as $handle => $rows) {
            foreach ($rows as $key => $source) {
                $messages = BasicTwig::getSandboxErrors($source, includeLineNumbers: false);
                if ($messages) {
                    $errors[$handle.'.'.$key] = $messages;
                }
            }
        }

        return $errors;
    }

    private static function fieldVariantLocks(array $properties, bool $attributes, bool $html): array
    {
        $locks = [];
        foreach (['placeholder' => $attributes, 'content' => $html] as $handle => $enabled) {
            if ($enabled && \array_key_exists($handle, $properties)) {
                $locks[$handle] = \is_string($properties[$handle]) && BasicTwig::isProtected($properties[$handle]);
            }
        }
        if ($attributes && \array_key_exists('attributes', $properties)) {
            $rows = [];
            foreach ((array) $properties['attributes'] as $group => $entries) {
                foreach ((array) $entries as $name => $source) {
                    if (null !== self::twigSources($name, true) || null !== self::twigSources($source, true)) {
                        $rows[$group][] = BasicTwig::editorSource((string) $name);
                    }
                }
            }
            $locks['attributes'] = (object) $rows;
        }

        return $locks;
    }

    private static function validateFields(FormRecord $form, \stdClass $payload, int $scopes, PersistFormEvent $event, array $message, bool $prepareBasic, bool $canEditAdvanced): void
    {
        $formId = $form->id;
        $saved = null === $formId ? [] : FormFieldRecord::find()->where(['formId' => $formId])->indexBy('uid')->all();
        $posted = isset($payload->layout->fields) ? array_column($payload->layout->fields, null, 'uid') : [];
        $storedTranslations = null === $formId ? [] : self::storedTranslations($formId);
        foreach (array_unique(array_merge(array_keys($saved), array_keys($posted))) as $uid) {
            $field = $posted[$uid] ?? null;
            if (isset($payload->layout->fields) && !$field) {
                continue;
            }

            $record = $saved[$uid] ?? null;
            $current = self::metadata($record->metadata ?? null);
            $next = $field ? (array) ($field->properties ?? []) : $current;
            $type = $field->typeClass ?? $record->type ?? '';
            if (!\is_string($type)) {
                continue;
            }

            $properties = [];
            if (FormTwigScope::FieldAttributes->isEnabled($scopes)) {
                $properties = ['attributes', 'placeholder'];
            }
            $html = FormTwigScope::HtmlBlocks->isEnabled($scopes) && is_a($type, HtmlField::class, true);
            if ($record && $record->type === $type && (bool) $record->getAttribute(PaymentFieldTwig::SETTING)) {
                array_push($properties, 'description', ...(
                    is_a($type, MollieField::class, true) ? ['redirectUrl'] : ['productName', 'redirectSuccess', 'redirectFailed']
                ));
            }
            $upload = $record && $record->type === $type && (bool) $record->getAttribute(UploadLocationTwig::SETTING);
            $uploadProperty = is_a($type, TableField::class, true) ? 'tableLayout' : 'defaultUploadLocation';
            if ($prepareBasic) {
                $prepare = static function (?\stdClass $incoming, array $stored) use ($uid, $html, $current, $next, $properties, $upload, $uploadProperty, $event, $canEditAdvanced): void {
                    if (!$incoming) {
                        return;
                    }
                    $handles = $properties;
                    if ($html && !empty($next['twig'])) {
                        $handles[] = 'content';
                        if (empty($current['twig'])) {
                            unset($stored['content']);
                        }
                    }
                    if ($upload) {
                        $handles[] = $uploadProperty;
                    }
                    foreach ($handles as $handle) {
                        if (!property_exists($incoming, $handle)) {
                            continue;
                        }

                        try {
                            if ('tableLayout' === $handle) {
                                foreach ($incoming->tableLayout as $index => $column) {
                                    if (TableField::COLUMN_TYPE_FILE === ($column->type ?? null) && isset($column->metadata->uploadLocation)) {
                                        $old = $stored[$handle][$index]['metadata']['uploadLocation'] ?? null;
                                        $column->metadata->uploadLocation = BasicTwig::prepare($old, $column->metadata->uploadLocation, $canEditAdvanced);
                                    }
                                }

                                continue;
                            }
                            $incoming->{$handle} = BasicTwig::prepareTree($stored[$handle] ?? null, $incoming->{$handle}, $canEditAdvanced);
                        } catch (\DomainException|\TypeError $exception) {
                            $event->addErrorsToResponse('fields', [$uid => [$handle => [Freeform::t($exception instanceof \TypeError ? AdvancedTwig::EDIT_DENIED : $exception->getMessage())]]]);
                        }
                    }
                };
                $prepare($field?->properties ?? null, $current);
                foreach ($payload->translations ?? [] as $site => $translations) {
                    $prepare($translations->fields->{$uid} ?? null, array_replace($current, $storedTranslations[$site]['fields'][$uid] ?? []));
                }
                if ($canEditAdvanced) {
                    continue;
                }

                $next = $field ? (array) ($field->properties ?? []) : $current;
            }

            $variants = [[$current, $next]];
            $submittedTranslations = (array) ($payload->translations ?? []);
            foreach (array_unique(array_merge(array_keys($storedTranslations), array_keys($submittedTranslations))) as $site) {
                $oldTranslation = $storedTranslations[$site]['fields'][$uid] ?? [];
                $candidate = \array_key_exists($site, $submittedTranslations)
                    ? (array) ($submittedTranslations[$site]->fields->{$uid} ?? [])
                    : $oldTranslation;
                $variants[] = [
                    array_replace($current, $oldTranslation),
                    array_replace($next, $candidate),
                ];
            }

            $permissionErrors = [];
            foreach ($variants as [$old, $new]) {
                if ($html && self::twigChanged(
                    !empty($current['twig']) ? ($old['content'] ?? null) : null,
                    !empty($next['twig']) ? ($new['content'] ?? null) : null,
                    $prepareBasic,
                )) {
                    $permissionErrors['content'] = $message;
                }
                foreach ($properties as $property) {
                    if (self::twigChanged($old[$property] ?? null, $new[$property] ?? null, $prepareBasic)) {
                        $permissionErrors[$property] = $message;
                    }
                }
                if ($upload && ($prepareBasic
                    ? self::twigChanged(self::uploadPaths($type, $old), self::uploadPaths($type, $new), true)
                    : UploadLocationTwig::sourceChanged($type, $old, $new))
                ) {
                    $permissionErrors[$uploadProperty] = $message;
                }
            }
            $permissionErrors = array_diff_key($permissionErrors, $event->getErrorsFor('fields')[$uid] ?? []);
            if ($permissionErrors) {
                $event->addErrorsToResponse('fields', [$uid => $permissionErrors]);
            }
        }
    }

    private static function validateRedirects(FormRecord $form, \stdClass $payload, PersistFormEvent $event, array $message, bool $prepareBasic, bool $canEditAdvanced): void
    {
        $saved = FormPageRecord::find()->where(['formId' => $form->id])->indexBy('uid')->all();
        $posted = isset($payload->layout->pages) ? array_column($payload->layout->pages, null, 'uid') : [];
        $storedTranslations = self::storedTranslations($form->id);
        foreach (array_unique(array_merge(array_keys($saved), array_keys($posted))) as $uid) {
            $page = $posted[$uid] ?? null;
            if (isset($payload->layout->pages) && !$page) {
                continue;
            }
            $current = self::metadata($saved[$uid]->metadata ?? null)['buttons']['saveRedirectUrl'] ?? '';
            if ($prepareBasic) {
                $prepare = static function (?\stdClass $incoming, string $stored) use ($uid, $event, $canEditAdvanced): void {
                    if (!isset($incoming->saveRedirectUrl) || !\is_string($incoming->saveRedirectUrl)) {
                        return;
                    }

                    try {
                        $source = $incoming->saveRedirectUrl;
                        if (!($canEditAdvanced || BasicTwig::isBasic($stored)) && SaveRedirectTwig::requiresAdvancedTwig($stored)
                            && AdvancedTwig::sourceChanged($stored, $source)
                        ) {
                            throw new \DomainException(AdvancedTwig::EDIT_DENIED);
                        }
                        if (!SaveRedirectTwig::requiresAdvancedTwig($source) && (!SaveRedirectTwig::requiresAdvancedTwig($stored) || BasicTwig::isBasic($stored))) {
                            return;
                        }
                        $incoming->saveRedirectUrl = BasicTwig::prepare($stored, $source, $canEditAdvanced, forceBasic: SaveRedirectTwig::requiresAdvancedTwig($source));
                    } catch (\DomainException $exception) {
                        $event->addErrorsToResponse('pages', [$uid => ['saveRedirectUrl' => [Freeform::t($exception->getMessage())]]]);
                    }
                };
                $prepare($page?->buttons ?? null, $current);
                foreach ($payload->translations ?? [] as $site => $translations) {
                    $prepare($translations->pages->{$uid} ?? null, $storedTranslations[$site]['pages'][$uid]['saveRedirectUrl'] ?? $current);
                }
                if ($canEditAdvanced || isset($event->getErrorsFor('pages')[$uid]['saveRedirectUrl'])) {
                    continue;
                }
            }
            $next = $page ? ($page->buttons->saveRedirectUrl ?? '') : $current;
            $variants = [[$current, $next]];
            $submittedTranslations = (array) ($payload->translations ?? []);
            foreach (array_unique(array_merge(array_keys($storedTranslations), array_keys($submittedTranslations))) as $site) {
                $oldTranslation = $storedTranslations[$site]['pages'][$uid]['saveRedirectUrl'] ?? null;
                $candidate = \array_key_exists($site, $submittedTranslations)
                    ? ($submittedTranslations[$site]->pages->{$uid}->saveRedirectUrl ?? null)
                    : $oldTranslation;
                $variants[] = [$oldTranslation ?? $current, $candidate ?? $next];
            }
            foreach ($variants as [$old, $new]) {
                if ($prepareBasic) {
                    $oldAdvanced = \is_string($old) && !BasicTwig::isBasic($old) && SaveRedirectTwig::requiresAdvancedTwig($old);
                    $newAdvanced = \is_string($new) && !BasicTwig::isBasic($new) && SaveRedirectTwig::requiresAdvancedTwig($new);
                    if (!AdvancedTwig::sourceChanged($oldAdvanced ? $old : '', $newAdvanced ? $new : '')) {
                        continue;
                    }
                }
                if (AdvancedTwig::sourceChanged($old, $new) && (
                    !\is_string($new) || SaveRedirectTwig::requiresAdvancedTwig($new)
                    || (\is_string($old) && SaveRedirectTwig::requiresAdvancedTwig($old))
                )) {
                    $event->addErrorsToResponse('pages', [$uid => ['saveRedirectUrl' => $message]]);

                    break;
                }
            }
        }
    }

    private static function validateIntegrations(FormRecord $form, array $integrations, bool $advancedMappings, PersistFormEvent $event, array $message, bool $prepareBasic, bool $canEditAdvanced): void
    {
        $ids = array_column($integrations, 'id');
        $defaults = IntegrationRecord::find()->where(['id' => $ids])->indexBy('id')->all();
        $saved = FormIntegrationRecord::find()->where(['formId' => $form->id, 'integrationId' => $ids])->indexBy('integrationId')->all();
        foreach ($integrations as $integration) {
            $id = $integration->id ?? null;
            if (!$id || !isset($defaults[$id])) {
                continue;
            }
            $current = array_replace(self::metadata($defaults[$id]->metadata), self::metadata($saved[$id]->metadata ?? null));
            if ($prepareBasic) {
                $values = (array) ($integration->values ?? []);
                if (Slack::class === $defaults[$id]->class && $defaults[$id]->allowAdvancedSlackTwig && \array_key_exists('message', $values)) {
                    try {
                        $values['message'] = BasicTwig::prepare($current['message'] ?? null, $values['message'], $canEditAdvanced);
                    } catch (\DomainException|\TypeError $exception) {
                        $event->addErrorsToResponse('integrations', [$id => ['message' => [Freeform::t($exception instanceof \TypeError ? AdvancedTwig::EDIT_DENIED : $exception->getMessage())]]]);
                    }
                }
                if ($advancedMappings) {
                    foreach (self::prepareMappingValues($current, $values, $canEditAdvanced) as $property => $error) {
                        $event->addErrorsToResponse('integrations', [$id => [$property => [$error]]]);
                    }
                } else {
                    $errors = self::validateRestrictedMappingValues($values);
                    if ($errors) {
                        $event->addErrorsToResponse('integrations', [$id => $errors]);
                    }
                }
                $integration->values = (object) $values;

                continue;
            }
            $next = array_replace($current, (array) ($integration->values ?? []));
            if (Slack::class === $defaults[$id]->class && $defaults[$id]->allowAdvancedSlackTwig
                && AdvancedTwig::sourceChanged($current['message'] ?? null, $next['message'] ?? null)
            ) {
                $event->addErrorsToResponse('integrations', [$id => ['message' => $message]]);
            }
            if (!$advancedMappings) {
                continue;
            }
            $oldSources = self::mappingSources($current);
            $newSources = self::mappingSources($next);
            foreach (array_unique(array_merge(array_keys($oldSources), array_keys($newSources))) as $property) {
                if (AdvancedTwig::sourceChanged($oldSources[$property] ?? [], $newSources[$property] ?? [])) {
                    $event->addErrorsToResponse('integrations', [$id => [$property => $message]]);
                }
            }
        }
    }

    private static function uploadPaths(string $type, array $metadata): mixed
    {
        return is_a($type, TableField::class, true)
            ? UploadLocationTwig::getTableUploadLocations($metadata['tableLayout'] ?? [])
            : ($metadata['defaultUploadLocation'] ?? null);
    }

    private static function storedTranslations(int $formId): array
    {
        $records = FormTranslationRecord::find()->where(['formId' => $formId])->indexBy('siteId')->all();

        return array_map(static fn (FormTranslationRecord $record): array => self::metadata($record->translations), $records);
    }

    private static function metadata(mixed $value): array
    {
        return (array) JsonHelper::decode($value, true);
    }

    private static function twigChanged(mixed $original, mixed $candidate, bool $advancedOnly = false): bool
    {
        return AdvancedTwig::sourceChanged(self::twigSources($original, $advancedOnly), self::twigSources($candidate, $advancedOnly));
    }

    private static function twigSources(mixed $value, bool $advancedOnly): mixed
    {
        if (\is_array($value) || \is_object($value)) {
            $sources = [];
            foreach ((array) $value as $key => $part) {
                $source = self::twigSources($part, $advancedOnly);
                if (null !== $source || null !== self::twigSources($key, $advancedOnly)) {
                    $sources[\is_string($key) && $advancedOnly ? BasicTwig::editorSource($key) : $key] = $source ?? '';
                }
            }

            return $sources ?: null;
        }

        return ($advancedOnly ? \is_string($value) && BasicTwig::isProtected($value) : AdvancedTwig::containsTwig($value)) ? $value : null;
    }
}
