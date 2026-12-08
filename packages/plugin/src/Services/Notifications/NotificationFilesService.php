<?php

namespace Solspace\Freeform\Services\Notifications;

use craft\helpers\StringHelper;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Exceptions\DataObjects\EmailTemplateException;
use Solspace\Freeform\Library\Exceptions\Notifications\NotificationException;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\BaseService;

class NotificationFilesService extends BaseService implements NotificationsServiceInterface
{
    public function getAll(bool $indexById = true): array
    {
        $notifications = [];

        $settings = Freeform::getInstance()->settings->getSettingsModel();
        foreach ($settings->listTemplatesInEmailTemplateDirectory() as $filePath => $name) {
            try {
                $model = NotificationTemplateRecord::createFromTemplate($filePath, false);

                $notifications[$model->filepath] = $model;
            } catch (EmailTemplateException $exception) {
                \Craft::$app->session->setError(
                    Freeform::t(
                        '{template}: {message}',
                        [
                            'template' => $name,
                            'message' => $exception->getMessage(),
                        ]
                    )
                );
            }
        }

        if (!$indexById) {
            return array_values($notifications);
        }

        return $notifications;
    }

    public function getById(mixed $id, bool $failOnError = true): ?NotificationTemplateRecord
    {
        $settings = Freeform::getInstance()->settings->getSettingsModel();
        foreach ($settings->listTemplatesInEmailTemplateDirectory() as $filePath => $name) {
            if ($id === $name) {
                try {
                    return NotificationTemplateRecord::createFromTemplate($filePath, $failOnError);
                } catch (EmailTemplateException $exception) {
                    \Craft::$app->session->setError(
                        Freeform::t(
                            '{template}: {message}',
                            [
                                'template' => $name,
                                'message' => $exception->getMessage(),
                            ]
                        )
                    );
                }
            }
        }

        return null;
    }

    public function create(string $name): NotificationTemplateRecord
    {
        $settings = $this->getSettingsService()->getSettingsModel();

        $templateName = StringHelper::toSnakeCase($name);
        $extension = '.twig';

        $templateDirectory = $this->getTemplateDirectory();
        if (null === $templateDirectory) {
            throw new NotificationException(
                Freeform::t('Email Template directory not set'),
                NotificationException::NO_EMAIL_DIR,
            );
        }

        $templatePath = $this->getTemplatePath($templateDirectory, $templateName.$extension);
        if (null === $templatePath || file_exists($templatePath)) {
            throw new NotificationException(
                Freeform::t("Template '{name}' already exists", ['name' => $templateName.$extension]),
                NotificationException::EXISTS,
            );
        }

        try {
            $written = $this->writeTemplate($templatePath, $settings->getEmailTemplateContent());
        } catch (\Exception) {
            $written = false;
        }

        if (!$written) {
            throw new NotificationException(
                'Could not get email template content. Please contact Solspace.',
                NotificationException::NO_CONTENT,
            );
        }

        return $this->getById($templateName.$extension);
    }

    public function save(NotificationTemplateRecord $record, bool $replaceExisting = true): bool
    {
        $emailDirectory = $this->getTemplateDirectory();
        if (null === $emailDirectory) {
            $record->addError('handle', 'Email Template directory not set');

            return false;
        }

        $handle = $record->handle;
        if (!\is_string($handle) || '' === trim($handle) || '.' === $handle || '..' === $handle) {
            $record->addError('handle', 'Invalid template file name');

            return false;
        }

        $newName = $handle.'.twig';
        $target = $this->getTemplatePath($emailDirectory, $newName);
        if (null === $target) {
            $record->addError('handle', 'Invalid template file name');

            return false;
        }

        $filepath = null !== $record->filepath ? $this->getTemplatePath($emailDirectory, $record->filepath) : null;
        if (null !== $record->filepath && (null === $filepath || !is_file($filepath))) {
            $record->addError('handle', 'File does not exist');

            return false;
        }

        $includeAttachments = $record->isIncludeAttachmentsEnabled() ? 'true' : 'false';
        $presetAssets = $record->getPresetAssets();
        if ($presetAssets) {
            // Note, we dont do anything if its using a Twig tag
            if (\is_array($presetAssets)) {
                $presetAssets = implode(',', $presetAssets);
            }
        } else {
            $presetAssets = '';
        }

        $pdfTemplateIds = $record->getPdfTemplateIdList();
        $pdfTemplateIds = implode(',', $pdfTemplateIds);

        $output = "{# subject: {$record->getSubject()} #}".\PHP_EOL;
        $output .= "{# fromEmail: {$record->getFromEmail()} #}".\PHP_EOL;
        $output .= "{# fromName: {$record->getFromName()} #}".\PHP_EOL;
        $output .= "{# replyToName: {$record->getReplyToName()} #}".\PHP_EOL;
        $output .= "{# replyToEmail: {$record->getReplyToEmail()} #}".\PHP_EOL;
        $output .= "{# cc: {$record->getCc()} #}".\PHP_EOL;
        $output .= "{# bcc: {$record->getBcc()} #}".\PHP_EOL;
        $output .= "{# includeAttachments: {$includeAttachments} #}".\PHP_EOL;
        $output .= "{# presetAssets: {$presetAssets} #}".\PHP_EOL;
        $output .= "{# pdfTemplates: {$pdfTemplateIds} #}".\PHP_EOL;
        $output .= "{# wrapperId: {$record->getWrapperId()} #}".\PHP_EOL;
        $output .= "{# templateName: {$record->name} #}".\PHP_EOL;
        $output .= "{# description: {$record->description} #}".\PHP_EOL;
        $output .= \PHP_EOL;

        $output .= $record->getBodyHtml();
        $output .= \PHP_EOL;

        if (!$record->isAutoText()) {
            $output .= '{# text #}'.\PHP_EOL;
            $output .= $record->getBodyText();
            $output .= \PHP_EOL.'{# /text #}';
            $output .= \PHP_EOL;
        }

        $originalInode = null !== $filepath && $filepath !== $target ? @fileinode($filepath) : false;
        $sameFile = false !== $originalInode && @fileinode($target) === $originalInode;
        if (!$this->writeTemplate($target, $output, $filepath, $replaceExisting)) {
            $record->addError('handle', 'Could not write the template file');

            return false;
        }

        if (false !== $originalInode) {
            clearstatcache(true);
            $sourceInode = @fileinode($filepath);
            $targetInode = @fileinode($target);
            // Replacing a file may preserve its original casing on case-insensitive filesystems.
            if ($sameFile && false !== $sourceInode && $sourceInode === $targetInode) {
                if (!@rename($filepath, $target)) {
                    $record->addError('handle', 'Could not rename the template file');

                    return false;
                }
            } elseif ($sourceInode === $originalInode && false !== $targetInode && !@unlink($filepath)) {
                $record->addError('handle', 'Could not remove the original template file');

                return false;
            }
        }

        $record->id = $newName;
        $record->filepath = $newName;

        return true;
    }

    public function duplicate(NotificationTemplateRecord $record): bool
    {
        $directory = $this->getTemplateDirectory();
        if (null === $directory || null === $record->filepath) {
            return false;
        }

        $source = $this->getTemplatePath($directory, $record->filepath);
        $target = $this->getTemplatePath($directory, $record->handle.'-copy.twig');
        if (null === $source || null === $target || !is_file($source)) {
            return false;
        }

        $content = @file_get_contents($source);

        return false !== $content && $this->writeTemplate($target, $content);
    }

    public function delete(mixed $id): bool
    {
        $record = $this->getById($id);
        if (!$record) {
            return false;
        }

        $directory = $this->getTemplateDirectory();
        if (null === $directory || null === $record->filepath) {
            return false;
        }

        $path = $this->getTemplatePath($directory, $record->filepath);

        return null !== $path && is_file($path) && @unlink($path);
    }

    private function getTemplateDirectory(): ?string
    {
        $configured = $this->getSettingsService()->getSettingsModel()->getAbsoluteEmailTemplateDirectory();
        $directory = null !== $configured && '' !== $configured ? realpath($configured) : false;

        return false !== $directory && is_dir($directory) && \dirname($directory) !== $directory ? $directory : null;
    }

    private function getTemplatePath(string $directory, string $filename): ?string
    {
        // Existing file templates can contain spaces, dots, and other valid filename characters.
        if (
            '' === $filename
            || '.' === $filename
            || '..' === $filename
            || str_contains($filename, '/')
            || str_contains($filename, '\\')
            || str_contains($filename, "\0")
            || ('\\' === \DIRECTORY_SEPARATOR && str_contains($filename, ':'))
        ) {
            return null;
        }

        $path = $directory.\DIRECTORY_SEPARATOR.$filename;

        return is_link($path) || (file_exists($path) && !is_file($path)) ? null : $path;
    }

    private function writeTemplate(string $target, string $content, ?string $original = null, bool $replaceExisting = true): bool
    {
        if (is_file($target)) {
            if (!$replaceExisting) {
                // A conversion can be retried after an identical copy was published.
                return @file_get_contents($target) === $content;
            }

            return $this->updateTemplate($target, $content);
        }

        $directory = \dirname($target);
        $temporary = @tempnam($directory, '.ff-notification-');
        if (false === $temporary) {
            return false;
        }

        try {
            if (\dirname($temporary) !== $directory || @file_put_contents($temporary, $content) !== \strlen($content)) {
                return false;
            }

            $permissions = null !== $original ? @fileperms($original) : false;

            if (!@chmod($temporary, false === $permissions ? 0666 & ~umask() : $permissions & 0777)) {
                return false;
            }

            return $replaceExisting ? @rename($temporary, $target) : @link($temporary, $target);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function updateTemplate(string $path, string $content): bool
    {
        // Keep ownership and ACLs, and allow edits when the directory itself is read-only.
        $file = @fopen($path, 'r+');
        if (false === $file) {
            return false;
        }

        try {
            if (!flock($file, \LOCK_EX)) {
                return false;
            }

            clearstatcache(true, $path);
            $entry = @lstat($path);
            $opened = fstat($file);
            if (
                false === $entry || false === $opened
                || 0100000 !== ($entry['mode'] & 0170000)
                || 1 !== $opened['nlink']
                || $entry['dev'] !== $opened['dev']
                || $entry['ino'] !== $opened['ino']
            ) {
                return false;
            }

            $previousContent = stream_get_contents($file);
            if (false === $previousContent) {
                return false;
            }

            if ($this->writeTemplateContents($file, $content)) {
                return true;
            }

            $this->writeTemplateContents($file, $previousContent);

            return false;
        } finally {
            fclose($file);
        }
    }

    /** @param resource $file */
    private function writeTemplateContents($file, string $content): bool
    {
        return rewind($file)
            && @fwrite($file, $content) === \strlen($content)
            && @ftruncate($file, \strlen($content))
            && @fflush($file);
    }
}
